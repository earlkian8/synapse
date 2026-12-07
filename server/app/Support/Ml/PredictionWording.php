<?php

namespace App\Support\Ml;

use App\Models\PerformanceForecast;
use App\Support\CheckIns\CheckInPulseQuestions;
use App\Support\Employees\EmployeeDisclosure;

/**
 * The predictive surfaces' words, as the screens say them — for everything that
 * describes a score outside its own page (the assistant; ADR 0058).
 *
 * The screens keep these in their TypeScript constants; this is the server-side
 * copy, so "At watch", "Below target" and "Appraisal still in draft" read the
 * same in chat as on the page. One value never leaves here: pay, which an
 * organisation's own attrition model may read as a signal, is withheld from the
 * assistant for everybody ({@see EmployeeDisclosure::WITHHELD}).
 */
final class PredictionWording
{
    /** Attrition risk tiers, most urgent first. */
    public const RISK_TIERS = ['high' => 'High risk', 'medium' => 'At watch', 'low' => 'Stable'];

    public const RISK_MEANING = [
        'high' => 'likely to leave — prioritise retention',
        'medium' => 'some risk — worth a check-in',
        'low' => 'settled — no immediate concern',
    ];

    /** Promotion readiness tiers, highest first. */
    public const READINESS_TIERS = ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];

    public const READINESS_MEANING = [
        'high' => 'at least twice as likely as average to be promoted',
        'medium' => 'at or above average odds of promotion',
        'low' => 'below average odds of promotion',
    ];

    /** Performance forecast bands, highest first. */
    public const BANDS = ['exceeds' => 'Exceeds', 'on_track' => 'On track', 'below' => 'Below target'];

    public const BAND_MEANING = [
        'exceeds' => 'projected to exceed expectations',
        'on_track' => 'projected to meet expectations',
        'below' => 'projected below target — may need support',
    ];

    /** Why a model declined somebody, and what would include them. */
    public const UNASSESSED = [
        AppraisalHistory::NO_APPRAISAL => ['No appraisal on record', 'complete an appraisal for them'],
        AppraisalHistory::APPRAISAL_IN_PROGRESS => ['Appraisal still in draft', 'submit their appraisal'],
        AppraisalHistory::NONE_BEFORE_PERIOD => ['Only appraised in the period being forecast', 'included once a later period is forecast'],
    ];

    /** Attrition values never named or valued outside the page: pay. */
    public const WITHHELD_INPUTS = ['monthly_salary'];

    /**
     * The attrition inputs and signals, in the page's order, with their labels: the
     * two recorded inputs, the eight quarterly answers (ADR 0115), then what only the
     * records hold. Labels of inputs from earlier models stay, so a stored run still
     * reads.
     */
    private const ATTRITION_INPUTS = [
        'tenure_years' => 'Tenure',
        'trainings_3y' => 'Training programmes, last 3 years',
        'job_security' => 'Feels their job is secure',
        'work_life_balance' => 'Work–life balance',
        'exhaustion' => 'Mental or emotional exhaustion',
        'physical_stress' => 'Physical stress',
        'commitment' => 'Commitment to the organisation',
        'deserved_promotion' => 'Getting the promotion they deserve',
        'environment_satisfaction' => 'Satisfaction with the work environment',
        'training_useful' => 'Benefits from training',
        'years_since_promotion' => 'Since last promotion',
        'ever_promoted' => 'Promoted here before',
        'overtime_hours_90d' => 'Overtime, last 90 days',
        'absences_90d' => 'Absences, last 90 days',
        'lates_90d' => 'Late arrivals, last 90 days',
        'months_since_recognition' => 'Since last recognised',
        'leave_days_365d' => 'Leave taken, last year',
        'team_mood' => 'Team mood',
        'team_engagement' => 'Team engagement',
        'team_leave_thoughts' => 'Team often thinking of leaving',
        'employment_type' => 'Employment type',
    ];

    /**
     * Reasons that are not inputs: composites an earlier model read (ADR 0101), by the
     * key a stored factor carries.
     */
    private const ATTRITION_INDICATOR_REASONS = [
        'withdrawal' => 'Withdrawal (absences and lateness)',
    ];

    /**
     * The readings of emotional states, as the page names them: the emotional ones
     * from the person's own quarterly answers, the behavioural ones from the records.
     * Effort–reward imbalance (an earlier reading) is read from pay, so it is never
     * stated outside the page either.
     */
    public const ATTRITION_INDICATORS = [
        'strain' => 'Strain',
        'job_insecurity' => 'Job insecurity',
        'weak_commitment' => 'Weak commitment',
        'passed_over' => 'Passed over',
        'workplace_discomfort' => 'Workplace discomfort',
        'stalled_growth' => 'Stalled growth',
        'withdrawal' => 'Withdrawal',
        'career_stagnation' => 'Career stagnation',
        'workload_strain' => 'Workload strain',
        'team_mood' => 'Team mood',
        'recognition_gap' => 'Recognition gap',
        'rest' => 'Rest',
    ];

    private const EMPLOYMENT_TYPES = ['regular' => 'Regular', 'probationary' => 'Probationary', 'part_time' => 'Part-time', 'contractual' => 'Contractual'];

    /**
     * An attrition input the assistant may state, as "Tenure: 1.5 yrs" — or null
     * for pay and for anything it does not know.
     */
    public static function attritionInput(string $key, mixed $value): ?string
    {
        if (in_array($key, self::WITHHELD_INPUTS, true) || ! isset(self::ATTRITION_INPUTS[$key]) || ! is_scalar($value)) {
            return null;
        }

        $answers = collect(CheckInPulseQuestions::all())->keyBy('key');

        $shown = match (true) {
            $answers->has($key) => collect($answers[$key]['options'])->firstWhere('value', (int) $value)['label'] ?? (string) $value,
            $key === 'employment_type' => self::EMPLOYMENT_TYPES[(string) $value] ?? (string) $value,
            in_array($key, ['tenure_years', 'years_since_promotion'], true) => self::years((float) $value),
            $key === 'trainings_3y' => self::count((float) $value, 'programme', 'programmes'),
            $key === 'ever_promoted' => (float) $value > 0 ? 'Yes' : 'Never',
            $key === 'overtime_hours_90d' => round((float) $value).' h',
            $key === 'absences_90d', $key === 'leave_days_365d' => self::count((float) $value, 'day', 'days'),
            $key === 'lates_90d' => self::count((float) $value, 'time', 'times'),
            $key === 'months_since_recognition' => self::years((float) $value / 12),
            $key === 'team_leave_thoughts' => self::percent((float) $value),
            default => self::number((float) $value),
        };

        return self::ATTRITION_INPUTS[$key].': '.$shown;
    }

    /**
     * The label of an attrition input that moved a score — or null for pay.
     */
    public static function attritionFactor(string $key): ?string
    {
        if (in_array($key, self::WITHHELD_INPUTS, true)) {
            return null;
        }

        return self::ATTRITION_INPUTS[$key] ?? self::ATTRITION_INDICATOR_REASONS[$key] ?? null;
    }

    /**
     * One behavioural-indicator reading as the assistant may state it — "Withdrawal: High
     * (in the score, +12.4 points)" — or null for one it may not (pay-derived) or does
     * not know.
     *
     * @param  array<string, mixed>  $reading
     */
    public static function attritionIndicator(array $reading): ?string
    {
        $label = self::ATTRITION_INDICATORS[$reading['key'] ?? ''] ?? null;

        if ($label === null || ! is_string($reading['level'] ?? null)) {
            return null;
        }

        $points = isset($reading['points']) && is_numeric($reading['points']) ? (float) $reading['points'] : null;
        $read = match (true) {
            ($reading['read'] ?? 'none') === 'none' => 'not in the score',
            $points === null || abs($points) < 0.05 => 'in the score, no effect here',
            default => 'in the score, '.($points > 0 ? '+' : '−').self::number(abs($points)).' points',
        };

        return "{$label}: {$reading['level']} ({$read})";
    }

    /**
     * A forecast in one line: "74% (likely 66–81) · On track, 71% chance".
     */
    public static function forecast(PerformanceForecast $forecast): string
    {
        $range = $forecast->predicted_low !== null && $forecast->predicted_high !== null
            ? ' (likely '.self::number((float) $forecast->predicted_low).'–'.self::number((float) $forecast->predicted_high).')'
            : '';

        return self::number((float) $forecast->predicted_rating).'%'.$range.' · '
            .(self::BANDS[$forecast->band] ?? (string) $forecast->band).', '.self::percent((float) $forecast->confidence).' chance';
    }

    /**
     * A 0–1 share as a whole percentage: "71%".
     */
    public static function percent(float $share): string
    {
        return round($share * 100).'%';
    }

    /**
     * A 0–100 risk or readiness score as the pages show it: a whole number, "54".
     */
    public static function score(float $score): string
    {
        return (string) (int) round($score);
    }

    /**
     * A rating or score with at most one decimal: "74", "73.5".
     */
    public static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }

    /**
     * "8 mos" under a year, "1.5 yrs" from one.
     */
    private static function years(float $years): string
    {
        if ($years < 1) {
            $months = max(0, (int) round($years * 12));

            return $months.' '.($months === 1 ? 'mo' : 'mos');
        }

        return number_format($years, 1).' yrs';
    }

    private static function count(float $value, string $one, string $many): string
    {
        $n = (int) round($value);

        return $n.' '.($n === 1 ? $one : $many);
    }
}
