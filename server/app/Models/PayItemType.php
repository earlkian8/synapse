<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasHashid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A kind of allowance or deduction the company pays or charges (ADR 0118): a
 * rice allowance, a transport allowance, a canteen charge, a uniform deduction.
 * People are given one as an {@see EmployeePayItem}. An earning is taxable
 * unless it is marked otherwise (the de minimis benefits are not). Archived
 * rather than deleted, so payslips keep naming it.
 */
class PayItemType extends Model
{
    use BelongsToOrganization, HasHashid, SoftDeletes;

    /** @var list<string> */
    public const KINDS = ['earning', 'deduction'];

    protected $fillable = [
        'organization_id',
        'name',
        'code',
        'kind',
        'is_taxable',
        'description',
        'is_active',
    ];

    protected $attributes = [
        'is_taxable' => true,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_taxable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<EmployeePayItem, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeePayItem::class);
    }

    /**
     * @param  Builder<PayItemType>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Whether it counts towards taxable pay: a deduction never does.
     */
    public function taxable(): bool
    {
        return $this->kind === 'earning' && $this->is_taxable;
    }
}
