<?php

namespace App\Support\CheckIns;

use App\Models\CheckInPulse;

/**
 * The quarterly questions (ADR 0115), defined once: the web page, the mobile app,
 * validation and the attrition model's mapper all read them from here.
 *
 * They are the eight questions the attrition model reads, in the words of the survey
 * it learned from (the Saudi Employee Attrition survey; its question number is
 * `survey`), each answer's value its code in the model — least to most of the thing
 * asked. `model/synapse_ml/attrition/features.py` (`PULSE`) holds the same wording
 * and codes; a test keeps the two in step.
 *
 * Unlike the monthly six they are **not confidential** — {@see NOTICE} says so, in
 * the words the person reads before answering — and every one may be skipped.
 */
final class CheckInPulseQuestions
{
    /** What the person is told before the first question, on the web and the phone. */
    public const NOTICE = 'Unlike your monthly answers, these are not kept from HR. They go into how likely '
        .'the system reads you are to leave, and HR sees that reading with the answers that moved it — '
        .'“often exhausted”, for example. Answer only what you are comfortable with: skip any question, '
        .'or all of them.';

    /** Why they are asked at all. */
    public const PURPOSE = 'Eight questions, once a quarter, about how your job feels — so HR can notice '
        .'early when work is wearing on someone, and what might help.';

    /**
     * Every question, in the order it is asked.
     *
     * @return list<array{key: string, prompt: string, survey: int, max: int, options: list<array{value: int, label: string}>}>
     */
    public static function all(): array
    {
        $question = fn (string $key, int $survey, string $prompt, array $answers): array => [
            'key' => $key,
            'prompt' => $prompt,
            'survey' => $survey,
            'max' => count($answers) - 1,
            'options' => array_map(fn (int $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($answers), $answers),
        ];

        return [
            $question('job_security', 30, 'Do you feel job security and job stability here?', ['No', 'Yes']),
            $question('work_life_balance', 27, 'How easy is it to balance your work life and your personal life?', ['Difficult', 'Medium', 'Easy']),
            $question('exhaustion', 29, 'Have you been feeling psychological exhaustion, or mental or emotional fatigue, from constant job stress?', ['No', 'Sometimes', 'Yes']),
            $question('physical_stress', 28, 'Have you been feeling physically stressed by physically demanding tasks at work?', ['No', 'Sometimes', 'Yes']),
            $question('commitment', 24, 'How strong is your emotional commitment to this organisation — wanting it to succeed, and wanting to contribute?', ['Low', 'Medium', 'High']),
            $question('deserved_promotion', 18, 'Are you getting the promotion you deserve here?', ['No', 'Yes']),
            $question('environment_satisfaction', 32, 'How satisfied are you with your work environment — the people around you, the facilities, the space itself?', ['Low', 'Medium', 'High']),
            $question('training_useful', 20, 'Have you benefited from the training the organisation has given you?', ['No', 'Yes']),
        ];
    }

    /**
     * The answer columns, in order — the attrition model's quarterly inputs.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }

    /**
     * Validation rules for the optional `pulse` set sent with a check-in: each answer
     * on its own scale, or null for a question skipped.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $rules = ['pulse' => ['sometimes', 'nullable', 'array']];

        foreach (self::all() as $question) {
            $rules["pulse.{$question['key']}"] = ['nullable', 'integer', "between:0,{$question['max']}"];
        }

        return $rules;
    }

    /**
     * One quarter's answers as their owner sees them.
     *
     * @return array<string, mixed>
     */
    public static function present(CheckInPulse $pulse): array
    {
        return [
            'quarter' => $pulse->quarter->toDateString(),
            'answers' => collect(self::keys())->mapWithKeys(fn (string $key): array => [$key => $pulse->{$key}])->all(),
            'answered' => count($pulse->answered()),
            'submitted_at' => $pulse->submitted_at->toIso8601String(),
        ];
    }
}
