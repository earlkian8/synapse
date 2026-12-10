<?php

namespace App\Http\Requests\Payroll;

use App\Support\Payroll\PayrollRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The company's payroll settings (ADR 0118): the schedule, the factors, the
 * premiums, and the contribution and tax tables. Rates are fractions (0.05 is
 * 5%); premiums are multiples of the hourly rate (1.25 is 125%).
 */
class PayrollSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'frequency' => ['required', Rule::in(array_keys(PayrollRules::FREQUENCIES))],
            'first_cutoff_day' => ['required', 'integer', 'min:1', 'max:27'],
            'week_ends_on' => ['required', 'integer', 'min:1', 'max:7'],
            'pay_day_lag' => ['required', 'integer', 'min:0', 'max:31'],
            'contribution_timing' => ['required', Rule::in(PayrollRules::CONTRIBUTION_TIMINGS)],
            'days_per_year' => ['required', 'integer', 'min:200', 'max:366'],
            'hours_per_day' => ['required', 'numeric', 'min:1', 'max:24'],
            'thirteenth_month_exempt' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'tax_table' => ['required', 'array', 'min:1', 'max:12'],
            'tax_table.*.over' => ['required', 'numeric', 'min:0', 'distinct'],
            'tax_table.*.base' => ['required', 'numeric', 'min:0'],
            'tax_table.*.rate' => ['required', 'numeric', 'min:0', 'max:1'],
            'convertible_leave' => ['present', 'array', 'max:30'],
            'convertible_leave.*' => ['string', 'max:20'],
        ];

        foreach (array_keys(PayrollRules::PREMIUMS) as $key) {
            $rules["premiums.{$key}"] = ['required', 'numeric', 'min:0', 'max:10'];
        }

        foreach (PayrollRules::STATUTORY as $agency => $fields) {
            foreach (array_keys($fields) as $field) {
                $rules["statutory.{$agency}.{$field}"] = str_contains($field, 'rate')
                    ? ['required', 'numeric', 'min:0', 'max:1']
                    : ['required', 'numeric', 'min:0', 'max:9999999'];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tax_table.*.over.distinct' => 'Two brackets start at the same income.',
            'statutory.*.*.max' => 'A rate is a fraction: 5% is 0.05.',
        ];
    }
}
