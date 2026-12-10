<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Stands up a new organisation's baseline: its set of built-in roles, each wired to
 * the permissions it should grant.
 *
 * Used both at registration (every new tenant gets its own role set) and by the
 * seeders (the demo tenant). Permissions themselves are global and code-defined
 * (see {@see PermissionRegistry}); only roles and their grants are per-organisation.
 */
class OrganizationProvisioner
{
    /**
     * Build the standard role set for an organisation and return its super-admin
     * role (the one granted to the owner). Idempotent — safe to re-run.
     */
    public static function provisionRoles(Organization $organization): Role
    {
        $all = PermissionRegistry::names();

        $superAdmin = null;

        foreach (self::roleBlueprints($all) as $blueprint) {
            $role = Role::updateOrCreate(
                ['organization_id' => $organization->id, 'name' => $blueprint['name']],
                [
                    'label' => $blueprint['label'],
                    'description' => $blueprint['description'],
                    'is_system' => $blueprint['is_system'],
                ],
            );

            $role->permissions()->sync(
                Permission::whereIn('name', $blueprint['permissions'])->pluck('id'),
            );

            if ($role->isSuperAdmin()) {
                $superAdmin = $role;
            }
        }

        return $superAdmin;
    }

    /**
     * Add a user to an organisation (idempotent), recording the membership that
     * lets them act in that tenant (ADR 0023). `$default` marks the org a fresh
     * login should land in — used for the first organisation a user joins.
     */
    public static function addMember(Organization $organization, User $user, bool $default = false): void
    {
        if ($user->isMemberOf($organization)) {
            if ($default) {
                $user->memberships()->updateExistingPivot($organization->id, ['is_default' => true]);
            }

            return;
        }

        $user->memberships()->attach($organization->id, [
            'is_default' => $default,
            'joined_at' => now(),
        ]);
    }

    /**
     * Admit an identity into an organisation as a working member: membership, the
     * organisation's baseline role, and — when a roster line is named — the link
     * that turns them into that employee.
     *
     * This is the ONE place a person becomes staff of a company. Both ways in
     * (accepting an invitation and being approved off a join code, ADR 0026) end
     * here, so neither can drift from the other. Idempotent.
     */
    public static function admit(Organization $organization, User $user, ?Employee $employee = null, string $role = Role::STAFF): void
    {
        // Their first company becomes the one a fresh login lands in.
        self::addMember($organization, $user, default: ! $user->memberships()->exists());

        // Roles are per-organisation, so resolve this one explicitly instead of
        // trusting whichever tenant happens to be bound. `syncWithoutDetaching`
        // adds it without disturbing the roles they hold at other companies.
        $baseline = Role::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('name', $role)
            ->first();

        if ($baseline !== null) {
            $user->roles()->syncWithoutDetaching([$baseline->id]);
        }

        $user->forgetCachedPermissions();

        if ($employee !== null && $employee->user_id === null) {
            $employee->forceFill(['user_id' => $user->id])->save();
        }
    }

    /**
     * Provision a brand-new organisation from a display name: unique slug, join
     * code, default roles. Returns the organisation and its super-admin role.
     *
     * @return array{0: Organization, 1: Role}
     */
    public static function create(string $name): array
    {
        $organization = Organization::create([
            'name' => $name,
            'slug' => self::uniqueSlug($name),
        ]);

        // Every organisation ships with a join code people can be given (ADR 0026).
        $organization->rotateJoinCode();

        return [$organization, self::provisionRoles($organization)];
    }

    /**
     * Found a new organisation with this person as its owner: the organisation,
     * their membership of it and its HR Manager role. Registration and "Create
     * workspace" both come through here, so an owner is made one way. The new
     * membership becomes the one a sign-in lands in only when it is their first.
     */
    public static function found(string $name, User $owner): Organization
    {
        // The roles below are wired to the global permission catalogue, so make
        // sure it exists (a fresh install where nobody has seeded yet).
        if (Permission::count() === 0) {
            PermissionSyncer::sync();
        }

        [$organization, $ownerRole] = self::create($name);

        self::addMember($organization, $owner, default: ! $owner->memberships()->exists());

        $owner->roles()->attach($ownerRole->id);
        $owner->forgetCachedPermissions();

        return $organization;
    }

    /**
     * Derive an organisation slug that is unique across all tenants.
     */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'org';
        $slug = $base;
        $i = 1;

        while (Organization::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    /**
     * The standard built-in roles every organisation starts with.
     *
     * @param  list<string>  $allPermissions
     * @return list<array{name: string, label: string, description: string, is_system: bool, permissions: list<string>}>
     */
    private static function roleBlueprints(array $allPermissions): array
    {
        return [
            // 1. HR Manager — the organisation owner. Full access to every module,
            //    predictive analytics, the assistant, setup, and administration.
            //    Granted every permission and bypasses all gates at runtime.
            [
                'name' => Role::HR_MANAGER,
                'label' => 'HR Manager',
                'description' => 'Organisation owner with full access to every module, analytics, the assistant, setup, and administration.',
                'is_system' => true,
                'permissions' => $allPermissions,
            ],

            // 2. Department Head — the supervisor. Approves leave, conducts
            //    performance evaluations, and has read visibility into the records
            //    and predictive signals of the workforce they oversee.
            [
                'name' => Role::DEPARTMENT_HEAD,
                'label' => 'Department Head',
                'description' => 'Supervisor who approves leave, conducts performance evaluations, and reviews team records and predictive signals.',
                'is_system' => true,
                'permissions' => [
                    // Self-service (as an employee themselves)
                    'attendance.clock', 'leave.request',
                    'events.respond', 'awards.participate',
                    'training.participate', 'offboarding.resign',
                    'check-ins.respond',
                    'discipline.respond',
                    'payroll.view-own',
                    // Reporting an incident about somebody on their team (ADR 0105)
                    'discipline.report',
                    // Interviewing the candidates they are assigned (ADR 0091)
                    'recruitment.interview',
                    // Team visibility
                    'employees.view',
                    'attendance.view',
                    'onboarding.view', 'offboarding.view',
                    'training.view', 'awards.view', 'events.view',
                    // Their people's mood, in groups of five or more (ADR 0102)
                    'check-ins.view',
                    // Supervisory actions
                    'leave.view', 'leave.manage',
                    'performance.view', 'performance.manage',
                    // Decision support (view-only) for their people
                    'analytics.performance.view',
                    'analytics.promotion.view',
                    'analytics.attrition.view',
                ],
            ],

            // 3. Staff — the regular employee. Self-service only: record attendance,
            //    file/cancel their own leave, answer their event invitations, take
            //    part in recognition, join training and follow their own sessions
            //    and certificates, resign, answer their exit interview and download
            //    their COE, interview a candidate when HR assigns them one
            //    (ADR 0091), and read their own payslips (ADR 0118).
            [
                'name' => Role::STAFF,
                'label' => 'Staff',
                'description' => 'Regular employee with self-service access: record attendance, file leave, answer invitations, recognise colleagues and join training.',
                'is_system' => true,
                'permissions' => [
                    'attendance.clock',
                    'leave.request',
                    'events.respond',
                    'awards.participate',
                    'training.participate',
                    'offboarding.resign',
                    'recruitment.interview',
                    'check-ins.respond',
                    'discipline.respond',
                    'payroll.view-own',
                ],
            ],
        ];
    }
}
