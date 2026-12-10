<?php

namespace App\Http\Requests\Payroll;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A standing allowance or deduction for one person (ADR 0118): which kind, how
 * much each run, and from when to when.
 */
class EmployeePayItemRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pay_item_type_id' => ['required', 'integer', TenantRule::exists('pay_item_types')->whereNull('deleted_at')->where('is_active', true)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pay_item_type_id.required' => 'Choose the kind of allowance or deduction.',
            'ends_on.after_or_equal' => 'It ends on or after the day it starts.',
        ];
    }
}
