<?php

namespace App\Http\Requests\Payroll;

use App\Support\Payroll\TimeRecords;
use App\Support\TenantRule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Daily time records to download (ADR 0122): the dates they cover — a pay
 * period at most — and, for everybody's, which department or whose names.
 */
class TimeRecordsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'department' => ['nullable', 'integer', TenantRule::exists('departments')],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $days = CarbonImmutable::parse($this->input('from'))->diffInDays(CarbonImmutable::parse($this->input('to'))) + 1;

                if ($days > TimeRecords::MAX_DAYS) {
                    $validator->errors()->add('to', 'A time record covers '.TimeRecords::MAX_DAYS.' days at most. Choose a pay period or a month.');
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
            'to.after_or_equal' => 'The period ends on or after the day it starts.',
        ];
    }
}
