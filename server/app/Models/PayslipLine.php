<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a {@see Payslip} (ADR 0118): an earning or a deduction, with the
 * quantity and rate behind it when it has them ("Overtime, 3.5 hours at
 * ₱140.63"). An earning may be negative — absences, lateness and undertime are
 * taken off the basic pay — and that is what makes "gross" read as on a
 * Philippine payslip.
 *
 * A line HR added by hand (`is_manual`) survives a recompute; every other line
 * is worked out again.
 */
class PayslipLine extends Model
{
    use BelongsToOrganization;

    /** @var list<string> */
    public const KINDS = ['earning', 'deduction'];

    /**
     * The categories that make up basic pay — what the 13th month is a twelfth
     * of (P.D. 851): the basic and what absences, lateness, undertime and
     * unpaid leave took off it.
     *
     * @var list<string>
     */
    public const BASIC = ['basic', 'not_employed', 'absence', 'half_day', 'unpaid_leave', 'late', 'undertime'];

    /** @var list<string> The government contributions, the employee's share. */
    public const STATUTORY = ['sss', 'philhealth', 'pagibig'];

    protected $fillable = [
        'organization_id',
        'payslip_id',
        'kind',
        'category',
        'label',
        'quantity',
        'unit',
        'rate',
        'amount',
        'is_taxable',
        'is_manual',
        'pay_item_type_id',
        'employee_loan_id',
        'created_by',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'rate' => 'decimal:4',
            'amount' => 'decimal:2',
            'is_taxable' => 'boolean',
            'is_manual' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Payslip, $this>
     */
    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    /**
     * @return BelongsTo<EmployeeLoan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(EmployeeLoan::class, 'employee_loan_id');
    }
}
