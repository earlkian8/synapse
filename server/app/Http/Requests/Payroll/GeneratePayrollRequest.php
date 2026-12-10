<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollRun;
use App\Support\TenantRule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Generate a payroll run (ADR 0118): what kind, the dates it pays, when it is
 * paid, who — everybody (optionally one department) or the people chosen — and
 * what it should take into account.
 */
class GeneratePayrollRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(PayrollRun::KINDS))],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'pay_date' => ['required', 'date'],
            'employee_ids' => ['nullable', 'array', 'min:1', 'max:2000'],
            'employee_ids.*' => ['integer', 'distinct', TenantRule::exists('employees')->whereNull('deleted_at')],
            'department_id' => ['nullable', 'integer', TenantRule::exists('departments')],
            'contributions' => ['boolean'],
            'withhold_tax' => ['boolean'],
            'pay_items' => ['boolean'],
            'loans' => ['boolean'],
            'leave_conversion' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $days = CarbonImmutable::parse($this->input('period_start'))->diffInDays(CarbonImmutable::parse($this->input('period_end'))) + 1;
                $limit = $this->input('kind') === 'thirteenth_month' ? 366 : PayrollRun::MAX_PERIOD_DAYS;

                if ($days > $limit) {
                    $validator->errors()->add('period_end', $this->input('kind') === 'thirteenth_month'
                        ? 'A 13th month run covers a year at most.'
                        : 'A run covers '.PayrollRun::MAX_PERIOD_DAYS.' days at most. Split a longer stretch into pay periods.');
                }

                if ($this->input('kind') === 'final_pay' && count((array) $this->input('employee_ids')) !== 1) {
                    $validator->errors()->add('employee_ids', 'Choose the one person final pay is for.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period_end.after_or_equal' => 'The period ends on or after the day it starts.',
            'employee_ids.min' => 'Choose at least one person, or pay everybody.',
        ];
    }
}
