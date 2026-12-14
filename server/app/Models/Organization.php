<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Files\Uploads;
use App\Support\JoinCode;
use App\Support\OrganizationClock;
use App\Support\Setup\CompanySetup;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A tenant: one organisation (company) per registration.
 *
 * Every business record in the system belongs to exactly one organisation and is
 * isolated from the others by a global query scope (see
 * {@see BelongsToOrganization}). The organisation also doubles
 * as the company profile — there is one per installation tenant, not a separate
 * `company_profiles` singleton (see ADR 0005).
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'join_code_enabled',
        'legal_name',
        'logo',
        'email',
        'phone',
        'address',
        'timezone',
        'attendance_closed_from',
        'attendance_closed_through',
        'default_work_schedule_id',
        'tin',
        'sss_employer_no',
        'philhealth_employer_no',
        'pagibig_employer_no',
        // Recognition (ADR 0071): the points a kudos carries, and how many kudos
        // a month one person can give with points.
        'kudos_points',
        'kudos_monthly_limit',
        // Mood check-ins (ADR 0102): whether the company runs them, and whether they
        // carry the quarterly questions the attrition model reads (ADR 0115), and
        // how often they are asked (ADR 0120).
        'check_ins_enabled',
        'check_in_pulse_enabled',
        'check_in_rhythm',
        // Who signs the documents the system generates (ADR 0077).
        'document_signatory_name',
        'document_signatory_title',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['logo_url'];

    /**
     * Mirrors the column defaults so a freshly-made instance answers the same as one
     * read back from the database. `timezone` is the clock attendance is judged on
     * — see {@see OrganizationClock}.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'join_code_enabled' => true,
        'timezone' => OrganizationClock::DEFAULT_TIMEZONE,
        'kudos_points' => 10,
        'kudos_monthly_limit' => 5,
        'check_ins_enabled' => true,
        'check_in_pulse_enabled' => true,
        'check_in_rhythm' => 'monthly',
    ];

    /**
     * `join_code` is deliberately absent from {@see $fillable}: it is a credential,
     * not a profile field, and only ever changes through {@see rotateJoinCode()}.
     * The two `setup_*` columns are absent for the same reason — they are the
     * tenant's own record of where it got to in guided setup, written only by
     * {@see CompanySetup}, never by an edit to the profile.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'join_code_enabled' => 'boolean',
            'setup_completed_at' => 'datetime',
            'setup_steps' => 'array',
            // The first and last dates the end-of-day job has closed (ADR 0041).
            'attendance_closed_from' => 'date',
            'attendance_closed_through' => 'date',
            'kudos_points' => 'integer',
            'kudos_monthly_limit' => 'integer',
            'check_ins_enabled' => 'boolean',
            'check_in_pulse_enabled' => 'boolean',
        ];
    }

    /**
     * Identities that are members of this organisation (ADR 0023). A user belongs
     * to many organisations through the `organization_user` pivot.
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_user')
            ->withPivot(['is_default', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * Roles defined within this organisation.
     *
     * @return HasMany<Role, $this>
     */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    /**
     * Employees (HR records) belonging to this organisation.
     *
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * The schedule anybody with no assignment and no department default works
     * (ADR 0037) — the company's ordinary hours.
     *
     * @return BelongsTo<WorkSchedule, $this>
     */
    public function defaultWorkSchedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'default_work_schedule_id')->withTrashed();
    }

    /**
     * Departments belonging to this organisation.
     *
     * @return HasMany<Department, $this>
     */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    /**
     * People waiting at the door — identities that typed this organisation's join
     * code but need HR to place them on the roster (ADR 0026).
     *
     * @return HasMany<OrganizationJoinRequest, $this>
     */
    public function joinRequests(): HasMany
    {
        return $this->hasMany(OrganizationJoinRequest::class);
    }

    /**
     * Claim tickets issued against this organisation's roster lines.
     *
     * @return HasMany<EmployeeInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(EmployeeInvitation::class);
    }

    /**
     * Issue a fresh join code, invalidating the current one. Used both to seed a
     * brand-new organisation and to cut off a code that has leaked.
     */
    public function rotateJoinCode(): string
    {
        $code = JoinCode::uniqueFor(self::class, 'join_code', JoinCode::ORGANIZATION_LENGTH);

        $this->forceFill(['join_code' => $code])->save();

        return $code;
    }

    /**
     * Whether this company has been through guided setup — either finishing the
     * wizard or deciding it would configure things itself. Until it has, an owner
     * signing in is taken to the wizard rather than an empty dashboard.
     * See {@see CompanySetup}.
     */
    public function hasFinishedSetup(): bool
    {
        return $this->setup_completed_at !== null;
    }

    /**
     * Resolve an organisation from a typed join code, or null when it matches
     * nothing or its owner has switched code entry off.
     *
     * Deliberately unscoped: the code is answered from *outside* any tenant, by
     * somebody who is not yet a member of the organisation they are naming.
     */
    public static function findByJoinCode(?string $code): ?self
    {
        $normalized = JoinCode::normalize($code);

        if ($normalized === '') {
            return null;
        }

        return self::query()
            ->where('join_code', $normalized)
            ->where('join_code_enabled', true)
            ->first();
    }

    /**
     * Scope to a free-text search over the names and contact email — the admin
     * portal's organisation list (ADR 0085).
     *
     * @param  Builder<Organization>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $needle = '%'.$term.'%';
        $like = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query->where(function (Builder $query) use ($needle, $like) {
            foreach (['name', 'legal_name', 'slug', 'email'] as $column) {
                $query->orWhere($column, $like, $needle);
            }
        });
    }

    /**
     * A link to the organisation's logo, if any (served to anybody — ADR 0087).
     *
     * @return Attribute<string|null, never>
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->logo
                ? Uploads::url($this->logo)
                : null,
        );
    }

    /**
     * The organisation's initials, for avatar fallbacks.
     */
    public function initials(): string
    {
        return mb_strtoupper(mb_substr((string) $this->name, 0, 2));
    }
}
