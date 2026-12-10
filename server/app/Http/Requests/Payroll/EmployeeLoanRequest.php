<?php

namespace App\Http\Requests\Payroll;

use App\Models\EmployeeLoan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A loan repaid out of pay (ADR 0118): what kind, its reference, the principal,
 * what each run deducts, from when — and, on a change, whether its deductions
 * are stopped.
 */
class EmployeeLoanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'type' => [$creating ? 'required' : 'sometimes', Rule::in(array_keys(EmployeeLoan::TYPES))],
            'reference_no' => ['nullable', 'string', 'max:40'],
            'principal' => [$creating ? 'required' : 'sometimes', 'numeric', 'gt:0', 'max:99999999'],
            'amortization' => [$creating ? 'required' : 'sometimes', 'numeric', 'gt:0', 'max:9999999'],
            'starts_on' => [$creating ? 'required' : 'sometimes', 'date'],
            'status' => ['sometimes', Rule::in(['active', 'stopped'])],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amortization.required' => 'Enter what each run deducts.',
            'starts_on.required' => 'Enter the first pay period it is deducted in.',
        ];
    }
}
