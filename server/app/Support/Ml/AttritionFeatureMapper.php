<?php

namespace App\Support\Ml;

use App\Models\Employee;
use App\Support\CheckIns\CheckInPulseQuestions;
use App\Support\CheckIns\CheckInResults;
use Carbon\CarbonImmutable;

/**
 * Translates an {@see Employee} into the feature vector the attrition model
 * expects (ADR 0115). The general model learned from the Saudi Employee Attrition
 * survey (model/synapse_ml/attrition/) and reads ten inputs, none about the employer
 * or who the person is, so it fits any company:
 *
 *  - **recorded** — tenure (the employee record), and training programmes completed
 *    in the last three years (Training);
 *  - **answered** — the eight quarterly questions of the check-in
 *    ({@see CheckInPulseQuestions}), from the person's latest answers.
 *
 * Values are sent in their natural units (years, programmes, answer codes). The
 * model's own pipeline bands them exactly as the survey did, so the ERP never needs
 * to know where the survey drew its lines.
 *
 * Everything else the ERP knows about someone's job — promotions, attendance, pay,
 * recognition, leave, their team's climate — is sent as a **signal**: the general
 * model never reads it (no question in the survey matched it), but it is stored with
 * every score, the behavioural readings are built from it, and an organisation's own
 * model can learn from it once it graduates (ADR 0046, 0102).
 *
 * A value is only sent when it is grounded in a record. A training count is sent
 * only where the organisation runs Training (a zero elsewhere would claim nobody was
 * trained); quarterly answers only when given within {@see PULSE_WINDOW_DAYS}, and only
 * the questions answered; attendance only when it was tracked. Anything not sent is
 * imputed as typical by the pipeline, which the assessor reflects in a lower
 * confidence.
 *
 * The expected loaded relations and aggregates are provided by
 * {@see AttritionRiskAssessor}: `promotions` (latest first), `latestCheckInPulse`,
 * `trainings_3y`, and the attendance aggregates named below.
 */
class AttritionFeatureMapper
{
    /** The attendance window the behavioural readings use ("the last 3 months"). */
    public const WINDOW_DAYS = 90;

    /** The training window the survey asked about ("in the last three years"). */
    public const TRAINING_YEARS = 3;

    /**
     * How old a person's quarterly answers may be and still be read: two quarters,
     * so one skipped quarter does not drop them, two do.
     */
    public const PULSE_WINDOW_DAYS = 184;

    /** Recognition older than this is read as this: the gap says "a long time" either way. */
    private const RECOGNITION_CAP_MONTHS = 60;

    /**
     * Build the feature dict for one employee. Only keys we can ground in real data
     * are returned; the inference service imputes any others.
     *
     * `$teamClimate` is each department's latest shown check-in result
     * ({@see CheckInResults::teamClimate()}), keyed by department id.
     * `$trainingTracked` is whether the organisation runs Training at all.
     *
     * @param  array<int, array{mood: float, engagement: float, leave_share: float}>  $teamClimate
     * @return array<string, float|int>
     */
    public function features(Employee $employee, array $teamClimate = [], bool $trainingTracked = false): array
    {
        $features = [];
        $now = now();

        // ── Recorded ───────────────────────────────────────────────────────
        $tenure = $employee->date_hired
            ? max(0.0, round($employee->date_hired->diffInYears($now), 2))
            : null;

        if ($tenure !== null) {
            $features['tenure_years'] = $tenure;
        }

        if ($trainingTracked && array_key_exists('trainings_3y', $employee->getAttributes())) {
            $features['trainings_3y'] = (int) $employee->getAttribute('trainings_3y');
        }

        // ── Answered: the latest quarterly questions ───────────────────────
        $pulse = $employee->relationLoaded('latestCheckInPulse') ? $employee->latestCheckInPulse : null;

        if ($pulse !== null && $pulse->submitted_at->gte($now->copy()->subDays(self::PULSE_WINDOW_DAYS))) {
            $features += $pulse->answered();
        }

        return $features + $this->records($employee, $tenure) + $this->signals($employee, $tenure, $teamClimate);
    }

    /**
     * What the ERP records about the job that the survey asked no question for: the
     * promotion cadence, attendance over the last 90 days, and pay. Read by the
     * behavioural readings and by an organisation's own model.
     *
     * @return array<string, float|int>
     */
    private function records(Employee $employee, ?float $tenure): array
    {
        $records = [];

        if ($employee->basic_salary !== null && (float) $employee->basic_salary > 0) {
            $records['monthly_salary'] = round((float) $employee->basic_salary, 2);
        }

        $lastPromotion = $employee->relationLoaded('promotions') ? $employee->promotions->first() : null;

        if ($lastPromotion?->effective_date) {
            $records['ever_promoted'] = 1;
            $records['years_since_promotion'] = max(0.0, round($lastPromotion->effective_date->diffInYears(now()), 2));
        } elseif ($employee->relationLoaded('promotions') && $tenure !== null) {
            // Never promoted: the wait is the whole tenure.
            $records['ever_promoted'] = 0;
            $records['years_since_promotion'] = $tenure;
        }

        if ((int) ($employee->attendance_days_90d ?? 0) > 0) {
            $records['absences_90d'] = (int) $employee->absences_90d;
            $records['lates_90d'] = (int) $employee->lates_90d;
            $records['overtime_hours_90d'] = round((int) ($employee->overtime_minutes_90d ?? 0) / 60, 2);
        }

        return $records;
    }

    /**
     * What an organisation's own model can learn from but the general one can't, as
     * no survey asked it (ADR 0102) — each sent only when the record grounds it:
     *
     *  - **team climate** — the person's department's latest shown check-in result:
     *    mood (1–5), engagement (UWES-3, 0–6), and the share who often or always think
     *    about leaving. A department's figure, never the person's own answers.
     *  - **months since recognition** — since their latest award or kudos; for
     *    someone never recognised, their whole tenure (as a wait for a promotion is).
     *  - **leave days in the last year** — approved leave taken, for people here a
     *    year or more (a newer hire's year is not a year).
     *
     * @param  array<int, array{mood: float, engagement: float, leave_share: float}>  $teamClimate
     * @return array<string, float>
     */
    private function signals(Employee $employee, ?float $tenure, array $teamClimate): array
    {
        $signals = [];
        $attributes = $employee->getAttributes();

        if (($climate = $teamClimate[$employee->department_id] ?? null) !== null) {
            $signals['team_mood'] = (float) $climate['mood'];
            $signals['team_engagement'] = (float) $climate['engagement'];
            $signals['team_leave_thoughts'] = (float) $climate['leave_share'];
        }

        if (array_key_exists('last_award_on', $attributes) || array_key_exists('last_kudos_at', $attributes)) {
            $last = collect([$attributes['last_award_on'] ?? null, $attributes['last_kudos_at'] ?? null])
                ->filter()
                ->map(fn (string $at): CarbonImmutable => CarbonImmutable::parse($at))
                ->max();

            $months = $last !== null ? $last->diffInMonths(now()) : ($tenure !== null ? $tenure * 12 : null);

            if ($months !== null) {
                $signals['months_since_recognition'] = round(min(self::RECOGNITION_CAP_MONTHS, max(0.0, (float) $months)), 1);
            }
        }

        if (array_key_exists('leave_days_365d', $attributes) && $tenure !== null && $tenure >= 1) {
            $signals['leave_days_365d'] = round((float) ($attributes['leave_days_365d'] ?? 0), 1);
        }

        return $signals;
    }
}
