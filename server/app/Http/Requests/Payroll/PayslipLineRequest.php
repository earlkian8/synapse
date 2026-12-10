<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A line added by hand to a draft payslip (ADR 0118): a one-off earning — a
 * bonus, a correction — or a deduction.
 */
class PayslipLineRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['earning', 'deduction'])],
            'label' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'is_taxable' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'label.required' => 'Say what it is for: it prints on the payslip.',
            'amount.gt' => 'Enter an amount above zero. Choose "deduction" to take money off.',
        ];
    }
}
