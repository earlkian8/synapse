<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Void an approved or released run (ADR 0118): the reason is kept with it.
 */
class VoidPayrollRunRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:1000']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reason.min' => 'Say what was wrong with it, so whoever reads the run later knows.'];
    }
}
