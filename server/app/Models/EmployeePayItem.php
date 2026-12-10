<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An allowance or deduction one person is paid or charged every run (ADR 0118),
 * from `starts_on` to `ends_on` (either open). The amount is per run, as it is
 * written on the payslip.
 */
class EmployeePayItem extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'employee_id',
        'pay_item_type_id',
        'amount',
        'starts_on',
        'ends_on',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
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
     * The kind, archived ones included, so an item keeps its name.
     *
     * @return BelongsTo<PayItemType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(PayItemType::class, 'pay_item_type_id')->withTrashed();
    }

    /**
     * The items in force at some point between two dates.
     *
     * @param  Builder<EmployeePayItem>  $query
     */
    public function scopeInForce(Builder $query, string $from, string $to): void
    {
        $query
            ->where(fn (Builder $q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $to))
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from));
    }
}
