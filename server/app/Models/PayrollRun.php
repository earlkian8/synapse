<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasHashid;
use App\Support\Payroll\PayrollRules;
use App\Support\Payroll\PayrollWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One payroll run (ADR 0118): everybody's pay for a date range, generated in
 * one go and carried by {@see PayrollWorkflow} from a draft that can be
 * recomputed and adjusted, through approval (which locks the figures), to
 * release (which shows the payslips to their people). A run that went wrong is
 * voided, with the reason, never edited after approval.
 *
 * Three kinds: a `regular` run over a pay period, a `thirteenth_month` run over
 * a year, and `final_pay` for one person leaving. `rules` holds the
 * {@see PayrollRules} it was worked out under, so changing the settings never
 * changes a payslip already made; `options` holds what was asked for when it
 * was generated.
 */
class PayrollRun extends Model
{
    use BelongsToOrganization, HasHashid;

    /** @var array<string, string> */
    public const KINDS = [
        'regular' => 'Regular payroll',
        'thirteenth_month' => '13th month pay',
        'final_pay' => 'Final pay',
    ];

    /** @var list<string> */
    public const STATUSES = ['draft', 'approved', 'released', 'void'];

    /** The longest date range one regular run may cover, in days. */
    public const MAX_PERIOD_DAYS = 62;

    protected $fillable = [
        'organization_id',
        'reference',
        'kind',
        'period_start',
        'period_end',
        'pay_date',
        'status',
        'options',
        'rules',
        'employee_count',
        'gross',
        'deductions',
        'net',
        'employer_cost',
        'notes',
        'created_by',
    ];

    protected $attributes = [
        'status' => 'draft',
        'kind' => 'regular',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'pay_date' => 'date',
            'options' => 'array',
            'rules' => 'array',
            'employee_count' => 'integer',
            'gross' => 'decimal:2',
            'deductions' => 'decimal:2',
            'net' => 'decimal:2',
            'employer_cost' => 'decimal:2',
            'computed_at' => 'datetime',
            'approved_at' => 'datetime',
            'released_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────────────

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? 'Payroll';
    }

    /**
     * The rules it was worked out under.
     */
    public function payrollRules(): PayrollRules
    {
        return PayrollRules::fromArray($this->rules ?? []);
    }

    /**
     * "Dec 1 – 15, 2026", "Nov 26 – Dec 10, 2026", "Jan 1 – Dec 31, 2026".
     */
    public function periodLabel(): string
    {
        $start = $this->period_start;
        $end = $this->period_end;

        if ($start->isSameMonth($end)) {
            return $start->format('M j').' – '.$end->format('j, Y');
        }

        return $start->isSameYear($end)
            ? $start->format('M j').' – '.$end->format('M j, Y')
            : $start->format('M j, Y').' – '.$end->format('M j, Y');
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    /**
     * @param  Builder<PayrollRun>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $query->where(fn (Builder $q) => $q
            ->where('reference', $like, "%{$term}%")
            ->orWhere('notes', $like, "%{$term}%"));
    }
}
