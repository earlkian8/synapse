<?php

namespace App\Http\Requests\CheckIns;

use App\Support\CheckIns\CheckInPulseQuestions;
use App\Support\CheckIns\CheckInQuestions;
use App\Support\CheckIns\CheckInWorkflow;
use Illuminate\Foundation\Http\FormRequest;

/**
 * This period's check-in (ADR 0102, 0120): an answer to every question it asks —
 * all six in {@see CheckInQuestions}, or the mood alone for a quick one — each on
 * its own scale, and an optional private note. With a full check-in once a
 * quarter, optionally, `pulse`: the quarterly questions (ADR 0115), each answered
 * or null for skipped.
 */
class CheckInRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $employee = $this->user()?->employee()->first();

        return CheckInQuestions::rules(app(CheckInWorkflow::class)->asksEverything($employee)) + CheckInPulseQuestions::rules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['*.required' => 'Answer every question — the check-in is saved only whole.'];
    }
}
