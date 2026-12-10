<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\CheckIns\CheckInResults;
use App\Support\Files\Uploads;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use BelongsToOrganization, HasFactory, SoftDeletes;

    /**
     * What `basic_salary` is (ADR 0118): a salary for the month, or a rate for
     * each day worked.
     *
     * @var list<string>
     */
    public const PAY_BASES = ['monthly', 'daily'];

    protected $fillable = [
        'organization_id',
        'user_id',
        'employee_no',
        'first_name',
        'middle_name',
        'last_name',
        'suffix',
        'birth_date',
        'gender',
        'civil_status',
        'email',
        'phone',
        'address',
        'photo',
        'department_id',
        'position_id',
        'manager_id',
        'work_schedule_id',
        'employment_type',
        'employment_status',
        'date_hired',
        'date_regularized',
        'basic_salary',
        // Whether `basic_salary` is a monthly salary or a daily rate (ADR 0118).
        'pay_basis',
        'bank_name',
        'bank_account_no',
        'tin',
        'sss_no',
        'philhealth_no',
        'pagibig_no',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['full_name'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'date_hired' => 'date',
            'date_regularized' => 'date',
            'basic_salary' => 'decimal:2',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────────────

    /**
     * The auth account linked to this employee, if any.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Claim tickets issued against this roster line, newest first (ADR 0026).
     *
     * @return HasMany<EmployeeInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(EmployeeInvitation::class)->latest('id');
    }

    /**
     * How far this roster line has got towards somebody actually using the app:
     *
     * - `active`  — an identity has claimed it and can sign in;
     * - `invited` — a claim ticket is outstanding, nobody has redeemed it yet;
     * - `none`    — nothing has been sent.
     *
     * Derived on every read rather than stored, because the `invited` state can
     * lapse on its own when the invitation expires and no writer would be watching.
     * Eager-load `invitations` on lists to keep this off the N+1 path.
     */
    public function appAccess(): string
    {
        if ($this->user_id !== null) {
            return 'active';
        }

        $outstanding = $this->relationLoaded('invitations')
            ? $this->invitations->contains(fn (EmployeeInvitation $invitation): bool => $invitation->isRedeemable())
            : $this->invitations()->outstanding()->exists();

        return $outstanding ? 'invited' : 'none';
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * @return BelongsTo<WorkSchedule, $this>
     */
    public function workSchedule(): BelongsTo
    {
        // withTrashed so an employee on an archived schedule still resolves it
        // (attendance computation and the detail view depend on it).
        return $this->belongsTo(WorkSchedule::class)->withTrashed();
    }

    /**
     * The sites this employee is based at, one marked primary (ADR 0040).
     *
     * @return BelongsToMany<WorkLocation, $this>
     */
    public function workLocations(): BelongsToMany
    {
        return $this->belongsToMany(WorkLocation::class, 'employee_work_locations')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    /**
     * Every schedule this employee has been assigned, newest range first — the
     * history behind `work_schedule_id` (ADR 0037).
     *
     * @return HasMany<EmployeeScheduleAssignment, $this>
     */
    public function scheduleAssignments(): HasMany
    {
        return $this->hasMany(EmployeeScheduleAssignment::class)->orderByDesc('effective_from')->orderByDesc('id');
    }

    /**
     * One-off shift overrides for particular dates (ADR 0037).
     *
     * @return HasMany<ShiftRosterEntry, $this>
     */
    public function rosterEntries(): HasMany
    {
        return $this->hasMany(ShiftRosterEntry::class);
    }

    /**
     * This employee's direct manager.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    /**
     * Employees who report to this one.
     *
     * @return HasMany<Employee, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(Employee::class, 'manager_id');
    }

    /**
     * @return HasMany<EmployeeDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * @return HasMany<EmployeeCertification, $this>
     */
    public function certifications(): HasMany
    {
        return $this->hasMany(EmployeeCertification::class);
    }

    /**
     * The allowances and deductions paid or charged every run (ADR 0118).
     *
     * @return HasMany<EmployeePayItem, $this>
     */
    public function payItems(): HasMany
    {
        return $this->hasMany(EmployeePayItem::class);
    }

    /**
     * Loans repaid out of pay (ADR 0118).
     *
     * @return HasMany<EmployeeLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(EmployeeLoan::class);
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return HasMany<EmployeePromotion, $this>
     */
    public function promotions(): HasMany
    {
        return $this->hasMany(EmployeePromotion::class);
    }

    /**
     * This employee's onboarding journey, if one has been started.
     *
     * @return HasOne<OnboardingCase, $this>
     */
    public function onboardingCase(): HasOne
    {
        return $this->hasOne(OnboardingCase::class);
    }

    /**
     * This employee's offboarding (exit) journey, if one has been started.
     *
     * @return HasOne<OffboardingCase, $this>
     */
    public function offboardingCase(): HasOne
    {
        return $this->hasOne(OffboardingCase::class);
    }

    /**
     * This employee's filed leave requests.
     *
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * This employee's per-type, per-year leave allocations.
     *
     * @return HasMany<LeaveBalance, $this>
     */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * This employee's Daily Time Records (one per day).
     *
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * This employee's raw attendance punch events.
     *
     * @return HasMany<AttendancePunch, $this>
     */
    public function attendancePunches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class);
    }

    /**
     * The PIN this employee clocks in with at a kiosk, if HR has issued one
     * (ADR 0092).
     *
     * @return HasOne<EmployeeKioskPin, $this>
     */
    public function kioskPin(): HasOne
    {
        return $this->hasOne(EmployeeKioskPin::class);
    }

    /**
     * This employee's performance evaluations (one per review period).
     *
     * @return HasMany<PerformanceEvaluation, $this>
     */
    public function performanceEvaluations(): HasMany
    {
        return $this->hasMany(PerformanceEvaluation::class);
    }

    /**
     * This employee's promotion-readiness scores (one per assessment run).
     *
     * @return HasMany<PromotionReadinessScore, $this>
     */
    public function promotionReadinessScores(): HasMany
    {
        return $this->hasMany(PromotionReadinessScore::class);
    }

    /**
     * This employee's attrition-risk scores (one per assessment run).
     *
     * @return HasMany<AttritionRiskScore, $this>
     */
    public function attritionRiskScores(): HasMany
    {
        return $this->hasMany(AttritionRiskScore::class);
    }

    /**
     * This employee's training-program enrollments.
     *
     * @return HasMany<TrainingEnrollment, $this>
     */
    public function trainingEnrollments(): HasMany
    {
        return $this->hasMany(TrainingEnrollment::class);
    }

    /**
     * Recognitions this employee has received.
     *
     * @return HasMany<EmployeeAward, $this>
     */
    /**
     * Kudos colleagues sent them (ADR 0071) — one of the recognitions the attrition
     * model's recognition gap is read from (ADR 0102).
     *
     * @return HasMany<Kudos, $this>
     */
    public function kudosReceived(): HasMany
    {
        return $this->hasMany(Kudos::class, 'to_employee_id');
    }

    /**
     * Their monthly check-ins (ADR 0102) — confidential: read only by them, and by
     * the aggregates in {@see CheckInResults}.
     *
     * @return HasMany<CheckIn, $this>
     */
    public function checkIns(): HasMany
    {
        return $this->hasMany(CheckIn::class);
    }

    /**
     * Their answers to the quarterly questions (ADR 0115), one row a quarter.
     *
     * @return HasMany<CheckInPulse, $this>
     */
    public function checkInPulses(): HasMany
    {
        return $this->hasMany(CheckInPulse::class);
    }

    /**
     * Their latest quarter's answers — what the attrition model reads.
     *
     * @return HasOne<CheckInPulse, $this>
     */
    public function latestCheckInPulse(): HasOne
    {
        return $this->hasOne(CheckInPulse::class)->latestOfMany('quarter');
    }

    public function awards(): HasMany
    {
        return $this->hasMany(EmployeeAward::class);
    }

    /**
     * This employee's invitations to events / meetings.
     *
     * @return HasMany<EventAttendee, $this>
     */
    public function eventAttendances(): HasMany
    {
        return $this->hasMany(EventAttendee::class);
    }

    // ── Accessors ────────────────────────────────────────────────────────────

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => trim(implode(' ', array_filter([
                $this->first_name,
                $this->middle_name,
                $this->last_name,
                $this->suffix,
            ]))),
        );
    }

    /**
     * The employee's photo as a servable URL: an absolute URL is passed through
     * as-is (e.g. seeded demo portraits), otherwise a link to the stored file
     * through the app (ADR 0087). Null when no photo is set.
     *
     * @return Attribute<string|null, never>
     */
    protected function photoUrl(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if (! $this->photo) {
                    return null;
                }

                return Str::startsWith($this->photo, ['http://', 'https://'])
                    ? $this->photo
                    : Uploads::url($this->photo);
            },
        );
    }

    /**
     * Build the employee's initials from their first and last name.
     */
    public function initials(): string
    {
        return mb_strtoupper(
            mb_substr((string) $this->first_name, 0, 1).mb_substr((string) $this->last_name, 0, 1)
        );
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    /**
     * Free-text search across the searchable columns.
     *
     * @param  Builder<Employee>  $query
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
            // `suffix` too: a full name as it is shown ("Juan Cruz Jr.") is
            // searched word by word, and a word no column holds matches nobody.
            foreach (['employee_no', 'first_name', 'middle_name', 'last_name', 'suffix', 'email', 'phone'] as $column) {
                $query->orWhere($column, $like, $needle);
            }
        });
    }
}
