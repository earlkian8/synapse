<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A loan repaid out of pay (ADR 0118): an SSS or Pag-IBIG loan the company
 * remits for, or one of its own. Each run deducts the amortization, never more
 * than is left.
 *
 * Only the principal is stored. What has been repaid is the sum of the loan's
 * payslip lines in approved and released runs, so a voided run gives its
 * payments back on its own, and the balance can never drift from the payslips.
 */
class EmployeeLoan extends Model
{
    use BelongsToOrganization;

    /** @var array<string, string> */
    public const TYPES = [
        'sss_salary' => 'SSS salary loan',
        'sss_calamity' => 'SSS calamity loan',
        'pagibig_multi_purpose' => 'Pag-IBIG multi-purpose loan',
        'pagibig_calamity' => 'Pag-IBIG calamity loan',
        'company' => 'Company loan',
        'cash_advance' => 'Cash advance',
    ];

    /** @var list<string> */
    public const STATUSES = ['active', 'paid', 'stopped'];

    /** The runs whose deductions count as repaid. */
    public const COUNTED_RUN_STATUSES = ['approved', 'released'];

    protected $fillable = [
        'organization_id',
        'employee_id',
        'type',
        'reference_no',
        'principal',
        'amortization',
        'starts_on',
        'status',
        'note',
        'created_by',
    ];

    protected $attributes = [
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'principal' => 'decimal:2',
            'amortization' => 'decimal:2',
            'starts_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<PayslipLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class);
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? 'Loan';
    }

    /**
     * @param  Builder<EmployeeLoan>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    /**
     * What has been repaid on each loan, through approved and released runs —
     * leaving out one run, so a draft being recomputed does not count itself.
     *
     * @param  list<int>  $loanIds
     * @return array<int, float>
     */
    public static function repaid(array $loanIds, ?int $exceptRunId = null): array
    {
        if ($loanIds === []) {
            return [];
        }

        return DB::table('payslip_lines')
            ->join('payslips', 'payslips.id', '=', 'payslip_lines.payslip_id')
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->whereIn('payslip_lines.employee_loan_id', $loanIds)
            ->whereIn('payroll_runs.status', self::COUNTED_RUN_STATUSES)
            ->when($exceptRunId !== null, fn ($q) => $q->where('payroll_runs.id', '!=', $exceptRunId))
            ->groupBy('payslip_lines.employee_loan_id')
            ->selectRaw('payslip_lines.employee_loan_id as loan_id, sum(payslip_lines.amount) as total')
            ->pluck('total', 'loan_id')
            ->map(fn ($total): float => round((float) $total, 2))
            ->all();
    }

    /**
     * What is left to repay, by the payslips so far.
     */
    public function balance(?float $repaid = null): float
    {
        $repaid ??= self::repaid([$this->id])[$this->id] ?? 0.0;

        return max(0.0, round((float) $this->principal - $repaid, 2));
    }
}
