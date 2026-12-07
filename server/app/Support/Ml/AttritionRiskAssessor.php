<?php

namespace App\Support\Ml;

use App\Models\AttritionRiskRun;
use App\Models\AttritionRiskScore;
use App\Models\Employee;
use App\Models\LocalModel;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\CheckIns\CheckInPulseQuestions;
use App\Support\CheckIns\CheckInResults;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The canonical operation behind the Attrition Risk module: score every active
 * employee through the attrition model and persist the result as a run.
 *
 * It is the single source of truth for "assess attrition risk" — the controller
 * (and any future scheduled job or assistant tool) calls this rather than
 * re-deriving the flow. It gathers the employees with their promotion history and
 * 90-day attendance aggregates, maps them to features
 * ({@see AttritionFeatureMapper}), asks the inference service ({@see MlClient}),
 * then writes an {@see AttritionRiskRun} with one {@see AttritionRiskScore} per
 * employee.
 *
 * The **confidence** is derived here, as for the performance forecast: the share of
 * the model's inputs grounded in the employee's own record or answers rather than
 * imputed. Someone who has not answered the quarterly questions (ADR 0115) is scored
 * on two inputs of ten, and the page says so.
 */
class AttritionRiskAssessor
{
    /** The inputs the general model reads that the ERP records (ADR 0115). */
    public const RECORDED_FEATURES = ['tenure_years', 'trainings_3y'];

    /**
     * Every input the attrition model takes: the two recorded, then the eight
     * quarterly answers ({@see CheckInPulseQuestions}). Confidence is the share present.
     */
    public const KEY_FEATURES = [
        ...self::RECORDED_FEATURES,
        'job_security',
        'work_life_balance',
        'exhaustion',
        'physical_stress',
        'commitment',
        'deserved_promotion',
        'environment_satisfaction',
        'training_useful',
    ];

    /**
     * Read from the organisation's own records and stored with every score, but not
     * inputs of the general model — the survey it learned from asked no question for
     * them (ADR 0102, 0115). They are what an organisation's own model can learn from
     * once it graduates, and what the behavioural readings beside the score are built
     * from. Not counted in the confidence.
     */
    public const SIGNAL_FEATURES = [
        'absences_90d',
        'lates_90d',
        'overtime_hours_90d',
        'years_since_promotion',
        'ever_promoted',
        'monthly_salary',
        'team_mood',
        'team_engagement',
        'team_leave_thoughts',
        'months_since_recognition',
        'leave_days_365d',
    ];

    public function __construct(
        private readonly MlClient $ml,
        private readonly AttritionFeatureMapper $mapper,
        private readonly CheckInResults $checkIns,
    ) {}

    /**
     * Run an assessment across all active employees.
     *
     * `$channel` is appended to the audit description (" via assistant").
     *
     * @throws MlException when there is nobody to assess or the service fails.
     */
    public function run(?User $actor, string $channel = ''): AttritionRiskRun
    {
        $since = today()->subDays(AttritionFeatureMapper::WINDOW_DAYS)->toDateString();
        $until = today()->toDateString();
        $window = fn ($query) => $query->whereBetween('work_date', [$since, $until]);

        $employees = Employee::query()
            ->where('employment_status', 'active')
            ->with(['promotions' => fn ($query) => $query->orderByDesc('effective_date'), 'latestCheckInPulse'])
            ->withCount([
                // Recorded input: training programmes completed in the last three years.
                'trainingEnrollments as trainings_3y' => fn ($query) => $query->where('status', 'completed')
                    ->where('completed_at', '>=', now()->subYears(AttritionFeatureMapper::TRAINING_YEARS)),
                'attendanceRecords as attendance_days_90d' => $window,
                'attendanceRecords as absences_90d' => fn ($query) => $window($query)->where('status', 'absent'),
                'attendanceRecords as lates_90d' => fn ($query) => $window($query)->where('late_minutes', '>', 0),
            ])
            ->withSum(['attendanceRecords as overtime_minutes_90d' => $window], 'overtime_minutes')
            // Signals for the organisation's own model (ADR 0102): the latest
            // recognition, and the leave taken over the last year.
            ->withMax('awards as last_award_on', 'awarded_on')
            ->withMax('kudosReceived as last_kudos_at', 'created_at')
            ->withSum(['leaveRequests as leave_days_365d' => fn ($query) => $query->where('status', 'approved')
                ->where('start_date', '>=', today()->subYear()->toDateString())], 'days')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        if ($employees->isEmpty()) {
            throw new MlException('There are no active employees to assess.');
        }

        // Build the inference batch, keeping each employee's feature snapshot. The
        // team climate is each department's latest *shown* check-in result, so no
        // score carries a figure the results screen would not show (ADR 0102).
        $climate = $this->checkIns->teamClimate();
        $trainingTracked = TrainingProgram::query()->exists();
        $snapshots = [];
        $instances = [];

        foreach ($employees as $employee) {
            $features = $this->mapper->features($employee, $climate, $trainingTracked);
            $snapshots[$employee->id] = $features;
            $instances[] = ['ref' => (string) $employee->id, 'features' => $features];
        }

        // The organisation's own model when it has graduated this surface (ADR 0046),
        // else the general one.
        $local = LocalModel::activeFor('attrition');
        $response = $this->ml->predict('attrition', $instances, $local?->variant());

        /** @var Collection<string, array<string, mixed>> $results */
        $results = collect($response['results'] ?? [])->keyBy('ref');

        $run = DB::transaction(function () use ($employees, $results, $snapshots, $response, $actor, $local): AttritionRiskRun {
            $rows = [];
            $tiers = ['low' => 0, 'medium' => 0, 'high' => 0];
            $scoreSum = 0.0;
            $confidenceSum = 0.0;

            foreach ($employees as $employee) {
                $result = $results->get((string) $employee->id);

                if ($result === null) {
                    continue;
                }

                $tier = in_array($result['tier'] ?? null, AttritionRiskScore::TIERS, true) ? $result['tier'] : 'low';
                $score = max(0.0, min(100.0, round((float) ($result['score'] ?? 0), 2)));
                $features = $snapshots[$employee->id] ?: [];
                $confidence = $this->confidence($features);

                $tiers[$tier]++;
                $scoreSum += $score;
                $confidenceSum += $confidence;

                $rows[] = [
                    'employee_id' => $employee->id,
                    'probability' => (float) ($result['probability'] ?? 0),
                    'score' => $score,
                    'tier' => $tier,
                    'confidence' => $confidence,
                    'factors' => $result['factors'] ?? null,
                    'explanation' => PredictionExplanation::forScore('attrition', $result),
                    'features' => $features ?: null,
                ];
            }

            $scored = count($rows);

            $run = AttritionRiskRun::create([
                'generated_by' => $actor?->id,
                'status' => 'completed',
                'model_version' => $response['model_version'] ?? null,
                'local_model_id' => $local?->id,
                'employees_scored' => $scored,
                'high_count' => $tiers['high'],
                'medium_count' => $tiers['medium'],
                'low_count' => $tiers['low'],
                'average_score' => $scored > 0 ? round($scoreSum / $scored, 2) : null,
                'average_confidence' => $scored > 0 ? round($confidenceSum / $scored, 3) : null,
                'reference' => PredictionExplanation::forRun($response),
            ]);

            $run->scores()->createMany($rows);

            return $run;
        });

        ActivityLogger::log(
            event: 'generated',
            description: "Ran an attrition-risk assessment ({$run->employees_scored} employees, {$run->high_count} high risk){$channel}",
            subject: $run,
            logName: 'attrition-risk',
        );

        return $run;
    }

    /**
     * Delete a historical run, and its scores with it (cascade).
     */
    public function delete(AttritionRiskRun $run, string $channel = ''): void
    {
        $run->delete();

        ActivityLogger::log(
            event: 'deleted',
            description: 'Deleted an attrition-risk assessment run'.$channel,
            logName: 'attrition-risk',
        );
    }

    /**
     * Confidence (0–1): the share of the model's inputs grounded in this employee's
     * real record or their own answers. The rest are imputed by the pipeline.
     *
     * @param  array<string, mixed>  $features
     */
    private function confidence(array $features): float
    {
        $present = collect(self::KEY_FEATURES)
            ->filter(fn (string $key): bool => array_key_exists($key, $features))
            ->count();

        return round($present / count(self::KEY_FEATURES), 3);
    }
}
