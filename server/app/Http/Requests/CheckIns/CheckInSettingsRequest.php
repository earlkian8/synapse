<?php

namespace App\Http\Requests\CheckIns;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Whether the workspace runs monthly check-ins (ADR 0102), and whether they carry the
 * quarterly questions the attrition model reads (ADR 0115) — either or both. The
 * five-answer bar for showing a group is deliberately not a setting.
 */
class CheckInSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'check_ins_enabled' => ['required_without:check_in_pulse_enabled', 'boolean'],
            'check_in_pulse_enabled' => ['required_without:check_ins_enabled', 'boolean'],
        ];
    }
}
