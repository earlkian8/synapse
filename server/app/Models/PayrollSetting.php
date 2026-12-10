<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Payroll\PayrollRules;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's payroll settings (ADR 0118): the pay schedule, the factors a rate
 * is converted by, the premium rates, and the contribution and tax tables. One
 * row per organisation, written the first time somebody saves the settings;
 * until then {@see PayrollRules::defaults()} stand in.
 *
 * A run never reads these live: it freezes them into `payroll_runs.rules` when
 * it is generated, and only a recompute of a draft reads them again.
 */
class PayrollSetting extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'pay_frequency',
        'first_cutoff_day',
        'week_ends_on',
        'pay_day_lag',
        'contribution_timing',
        'days_per_year',
        'hours_per_day',
        'premiums',
        'statutory',
        'tax_table',
        'thirteenth_month_exempt',
        'convertible_leave',
    ];

    protected function casts(): array
    {
        return [
            'first_cutoff_day' => 'integer',
            'week_ends_on' => 'integer',
            'pay_day_lag' => 'integer',
            'days_per_year' => 'integer',
            'hours_per_day' => 'float',
            'premiums' => 'array',
            'statutory' => 'array',
            'tax_table' => 'array',
            'thirteenth_month_exempt' => 'float',
            'convertible_leave' => 'array',
        ];
    }

    /**
     * The company's rules as they stand: its saved settings over the defaults.
     */
    public static function rules(): PayrollRules
    {
        $setting = self::query()->first();

        return $setting === null ? PayrollRules::defaults() : PayrollRules::fromSetting($setting);
    }
}
