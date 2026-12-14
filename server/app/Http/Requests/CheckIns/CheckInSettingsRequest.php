<?php

namespace App\Http\Requests\CheckIns;

use App\Support\CheckIns\CheckInRhythm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The workspace's check-in settings: whether it runs check-ins (ADR 0102), how
 * often (ADR 0120), and whether they carry the quarterly questions the attrition
 * model reads (ADR 0115) — any one of them at a time. The five-person bar for
 * showing a group is deliberately not a setting, and neither is which questions a
 * check-in asks: the rhythm decides that.
 */
class CheckInSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'check_ins_enabled' => ['required_without_all:check_in_pulse_enabled,check_in_rhythm', 'boolean'],
            'check_in_pulse_enabled' => ['required_without_all:check_ins_enabled,check_in_rhythm', 'boolean'],
            'check_in_rhythm' => ['required_without_all:check_ins_enabled,check_in_pulse_enabled', 'string', Rule::in(CheckInRhythm::ALL)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['check_in_rhythm.in' => 'Choose every day, week, two weeks, month or quarter.'];
    }
}
