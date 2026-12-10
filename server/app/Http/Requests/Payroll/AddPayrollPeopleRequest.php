<?php

namespace App\Http\Requests\Payroll;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add people to a draft run (ADR 0118).
 */
class AddPayrollPeopleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_ids' => ['required', 'array', 'min:1', 'max:2000'],
            'employee_ids.*' => ['integer', 'distinct', TenantRule::exists('employees')->whereNull('deleted_at')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['employee_ids.required' => 'Choose who to add.'];
    }
}
