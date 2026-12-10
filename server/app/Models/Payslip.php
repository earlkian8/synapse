<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasHashid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person's pay in a {@see PayrollRun} (ADR 0118), line by line.
 *
 * It keeps a copy of who they were when it was made — name, number, department,
 * position, government numbers and bank account (`employee`) — and the rate,
 * the attendance it was worked out from and the contributions behind its
 * deductions, so a printed payslip reads the same however the record changes
 * later. The totals are kept with it, and are always the sum of its lines.
 */
class Payslip extends Model
{
    use BelongsToOrganization, HasHashid;

    protected $fillable = [
        'organization_id',
        'payroll_run_id',
        'employee_id',
        'employee',
        'period_start',
        'period_end',
        'pay_basis',
        'rate',
        'daily_rate',
        'hourly_rate',
        'attendance',
        'contributions',
        'gross',
        'taxable',
        'deductions',
        'net',
        'employer_cost',
        'warnings',
    ];

    protected function casts(): array
    {
        return [
            'employee' => 'array',
            'period_start' => 'date',
            'period_end' => 'date',
            'rate' => 'decimal:2',
            'daily_rate' => 'decimal:4',
            'hourly_rate' => 'decimal:4',
            'attendance' => 'array',
            'contributions' => 'array',
            'gross' => 'decimal:2',
            'taxable' => 'decimal:2',
            'deductions' => 'decimal:2',
            'net' => 'decimal:2',
            'employer_cost' => 'decimal:2',
            'warnings' => 'array',
            'viewed_at' => 'datetime',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────────────

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /**
     * The person, archived ones included: a payslip outlives the record.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id')->withTrashed();
    }

    /**
     * @return HasMany<PayslipLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class)->orderBy('sort')->orderBy('id');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** The name it was made out to. */
    public function name(): string
    {
        return (string) ($this->employee['name'] ?? 'Employee');
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    /**
     * Payslips their people may see: those of released runs.
     *
     * @param  Builder<Payslip>  $query
     */
    public function scopeReleased(Builder $query): void
    {
        $query->whereHas('run', fn (Builder $q) => $q->where('status', 'released'));
    }

    /**
     * By the person it was made out to.
     *
     * @param  Builder<Payslip>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $query->whereHas('person', fn (Builder $q) => $q->search($term));
    }
}
