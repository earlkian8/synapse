<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The canonical catalogue of every permission in the system.
 *
 * This class — not the database — is the single source of truth for which
 * permissions exist. Gates are defined from it at boot, and the `permissions`
 * table is synced from it (see PermissionRegistrar / the seeder). To add a
 * permission to a module, add it here and re-sync.
 */
class PermissionRegistry
{
    /**
     * Permissions keyed by their UI group, then by permission name => label.
     *
     * @var array<string, array<string, string>>
     */
    public const GROUPS = [
        'Employee Management' => [
            'employees.view' => 'View employees',
            'employees.create' => 'Create employees',
            'employees.update' => 'Edit employees',
            'employees.delete' => 'Archive employees',
            'employees.restore' => 'Restore archived employees',
            'employees.force-delete' => 'Permanently delete employees',
            'employees.export' => 'Export employees',
            'employees.manage-documents' => 'Manage employee documents & records',
            'employees.invite' => 'Invite employees to the app & review join requests',
        ],
        'Recruitment' => [
            'recruitment.view' => 'View recruitment',
            'recruitment.create' => 'Create postings & applicants',
            'recruitment.update' => 'Edit postings & applicants',
            'recruitment.delete' => 'Delete postings & applicants',
            'recruitment.manage-pipeline' => 'Move applications & reject',
            'recruitment.schedule-interviews' => 'Schedule & record interviews',
            'recruitment.interview' => 'Interview the candidates you\'re assigned: see them & record your verdict (self-service)',
            'recruitment.hire' => 'Hire applicants (create employees)',
            'recruitment.export' => 'Export recruitment data',
            'recruitment.configure-pipelines' => 'Configure pipeline templates (stages)',
        ],
        'Onboarding' => [
            'onboarding.view' => 'View onboarding',
            'onboarding.manage' => 'Start onboarding & manage checklists',
            'onboarding.manage-programs' => 'Manage onboarding programs (templates)',
        ],
        'Leave Management' => [
            'leave.view' => 'View leave requests & balances',
            'leave.request' => 'File & cancel leave requests',
            'leave.manage' => 'Approve / reject leave & set balances',
        ],
        'Attendance' => [
            'attendance.view' => 'View attendance & time records',
            'attendance.manage' => 'Manual entry, corrections & approvals',
            'attendance.clock' => 'Clock in / out (self-service)',
            'attendance.roster.view' => 'View the shift roster',
            'attendance.roster.manage' => 'Assign schedules & set one-off shift overrides',
            'attendance.kiosks.manage' => 'Set up kiosks & issue the PINs people without a phone clock in with',
            'attendance.qr.manage' => 'Set up QR stations & read who scanned them, refusals included',
            'attendance.qr.display' => 'Show a QR station\'s code on a screen, for people to scan with their phone',
        ],
        'Performance Management' => [
            'performance.view' => 'View performance evaluations',
            'performance.manage' => 'Open, score, submit & acknowledge evaluations',
        ],
        'Predictive Analytics' => [
            'analytics.promotion.view' => 'View promotion readiness',
            'analytics.promotion.manage' => 'Run promotion-readiness assessments',
            'analytics.performance.view' => 'View performance forecast',
            'analytics.performance.manage' => 'Run performance forecasts',
            'analytics.attrition.view' => 'View attrition risk',
            'analytics.attrition.manage' => 'Run attrition-risk assessments',
        ],
        'Training & Development' => [
            'training.view' => 'View training programs & enrollments',
            'training.manage' => 'Manage programs, enroll & grade; decide requests to join; run sessions & attendance; record costs & budgets',
            'training.participate' => 'Browse training, join or ask to join a program & follow your own sessions and certificates (self-service)',
        ],
        'Awards & Recognition' => [
            'awards.view' => 'View awards & recognition',
            'awards.manage' => 'Give, edit & remove recognitions; review nominations & redemptions',
            'awards.participate' => 'Give kudos, nominate colleagues & redeem rewards (self-service)',
        ],
        'Check-ins' => [
            'check-ins.view' => 'View team check-in results (groups of five or more only)',
            'check-ins.manage' => 'Set how often check-ins come, or turn them off',
            'check-ins.respond' => 'Answer your own check-ins (self-service)',
        ],
        'Events & Meetings' => [
            'events.view' => 'View events & meetings',
            'events.manage' => 'Schedule events, book rooms, invite attendees & track responses',
            'events.respond' => 'Answer your own invitations & subscribe to them (self-service)',
        ],
        'Discipline' => [
            'discipline.view' => 'View disciplinary cases & conduct records',
            'discipline.manage' => 'Issue notices to explain, hold hearings, decide cases & keep the code of conduct',
            'discipline.report' => 'Report an incident about an employee, and follow the reports you filed',
            'discipline.respond' => 'Read the notices served on you, acknowledge them & answer in writing (self-service)',
        ],
        'Offboarding' => [
            'offboarding.view' => 'View offboarding & clearance',
            'offboarding.manage' => 'Start exits, manage clearance & finalize',
            'offboarding.manage-programs' => 'Manage clearance templates (programs)',
            'offboarding.resign' => 'File your own resignation, answer your exit interview & download your Certificate of Employment (self-service)',
        ],
        'Payroll' => [
            'payroll.view' => 'View payroll runs, payslips, registers & remittances',
            'payroll.manage' => 'Generate & recompute payroll, adjust payslips, and keep pay items & loans',
            'payroll.approve' => 'Approve, release & void payroll runs',
            'payroll.view-own' => 'See & download your own payslips (self-service)',
        ],
        'Company Setup' => [
            'setup.company.view' => 'View company profile',
            'setup.company.manage' => 'Manage company profile',
            'setup.schedule.view' => 'View work schedules & holidays',
            'setup.schedule.manage' => 'Manage work schedules & holidays',
            'setup.attendance-policies.view' => 'View attendance policies',
            'setup.attendance-policies.manage' => 'Manage attendance policies',
            'setup.locations.view' => 'View work locations',
            'setup.locations.manage' => 'Manage work locations, their fences & who is based there',
            'setup.departments.view' => 'View departments & positions',
            'setup.departments.manage' => 'Manage departments & positions',
            'setup.leave-types.view' => 'View leave types',
            'setup.leave-types.manage' => 'Manage leave types',
            'setup.kpi.view' => 'View KPI & evaluation criteria',
            'setup.kpi.manage' => 'Manage KPI & evaluation criteria',
            'setup.award-types.view' => 'View award types',
            'setup.award-types.manage' => 'Manage award types',
            'setup.certificates.view' => 'View certificate designs',
            'setup.certificates.manage' => 'Design certificates & choose the default for each kind',
            'setup.payroll.view' => 'View payroll settings: pay schedule, rates, contribution & tax tables',
            'setup.payroll.manage' => 'Manage payroll settings & the kinds of allowance and deduction',
        ],
        'User Management' => [
            'users.view' => 'View users',
            'users.create' => 'Create users',
            'users.update' => 'Edit users',
            'users.delete' => 'Archive users',
            'users.restore' => 'Restore archived users',
            'users.force-delete' => 'Permanently delete users',
            'users.manage-status' => 'Activate / deactivate users',
            'users.reset-password' => 'Reset user passwords',
            'users.export' => 'Export users',
        ],
        'Roles & Permissions' => [
            'roles.view' => 'View roles',
            'roles.create' => 'Create roles',
            'roles.update' => 'Edit roles & permissions',
            'roles.delete' => 'Delete roles',
            'roles.assign' => 'Assign roles to users',
        ],
        'Activity Logs' => [
            'activity-logs.view' => 'View activity logs',
            'activity-logs.delete' => 'Delete & clear activity logs',
            'activity-logs.export' => 'Export activity logs',
        ],
        'Notifications' => [
            'notifications.send' => 'Send & broadcast notifications',
        ],
        'Product Tour' => [
            'product-tour.view' => 'See how people move through the product tour, stop by stop',
        ],
        'Reports' => [
            'reports.share-layouts' => 'Share report layouts with the whole company, and edit or remove the shared ones',
        ],
        'Data Export' => [
            'data-export.view' => 'View the data export history',
            'data-export.create' => 'Export the workspace\'s records & download your archives',
        ],
    ];

    /**
     * Every permission group with its name/label pairs, for the frontend.
     *
     * @return list<array{group: string, permissions: list<array{name: string, label: string}>}>
     */
    public static function groups(): array
    {
        return collect(self::GROUPS)
            ->map(fn (array $permissions, string $group): array => [
                'group' => $group,
                'permissions' => collect($permissions)
                    ->map(fn (string $label, string $name): array => [
                        'name' => $name,
                        'label' => $label,
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * A flat list of every permission name.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return self::all()->keys()->all();
    }

    /**
     * Every permission as name => [label, group].
     *
     * @return Collection<string, array{label: string, group: string}>
     */
    public static function all(): Collection
    {
        return collect(self::GROUPS)->flatMap(
            fn (array $permissions, string $group): array => collect($permissions)
                ->map(fn (string $label): array => ['label' => $label, 'group' => $group])
                ->all()
        );
    }

    /**
     * Resolve the human group a permission belongs to.
     */
    public static function groupFor(string $permission): ?string
    {
        return self::all()->get($permission)['group'] ?? null;
    }

    /**
     * The permissions a phrase names — for the assistant, where people say
     * "approve leave" rather than `leave.manage`. In order of preference: a key
     * ("leave.manage"), a label ("Approve / reject leave & set balances"), a
     * whole group ("Leave Management"), then the one permission whose key or
     * label holds every word of the phrase. Returns the names and, when there are none, why.
     *
     * @return array{0: list<string>, 1: string}
     */
    public static function lookup(string $needle): array
    {
        $needle = trim($needle);
        $lower = Str::lower($needle);

        if ($needle === '') {
            return [[], 'Say which permission.'];
        }

        $all = self::all();

        if ($all->has($lower)) {
            return [[$lower], ''];
        }

        $byLabel = $all->filter(fn (array $p): bool => Str::lower($p['label']) === $lower)->keys()->all();

        if ($byLabel !== []) {
            return [$byLabel, ''];
        }

        $group = collect(self::GROUPS)->first(fn (array $permissions, string $name): bool => Str::lower($name) === $lower);

        if ($group !== null) {
            return [array_keys($group), ''];
        }

        // Every word of the phrase, in the key or label: "approve leave" finds
        // "Approve / reject leave & set balances".
        $words = preg_split('/\s+/', $lower) ?: [];
        $partial = $all->filter(function (array $p, string $name) use ($words): bool {
            $haystack = $name.' '.Str::lower($p['label']);

            return collect($words)->every(fn (string $word): bool => str_contains($haystack, $word));
        })->keys()->all();

        return match (count($partial)) {
            0 => [[], 'No permission is called “'.Str::limit($needle, 60).'”.'],
            1 => [$partial, ''],
            default => [[], 'More than one permission matches “'.Str::limit($needle, 60).'”: '.implode(', ', array_slice($partial, 0, 6)).(count($partial) > 6 ? ', …' : '').'. Name one.'],
        };
    }
}
