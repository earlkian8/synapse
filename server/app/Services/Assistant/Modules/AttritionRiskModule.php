<?php

namespace App\Services\Assistant\Modules;

use App\Models\AttritionRiskRun;
use App\Models\AttritionRiskScore;
use App\Models\User;
use App\Support\CheckIns\CheckInPulseQuestions;
use App\Support\Ml\AttritionRiskAssessor;
use App\Support\Ml\Graduation\ModelGraduation;
use App\Support\Ml\MlClient;
use App\Support\Ml\PredictionWording;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Attrition Risk capability (ADR 0058): how likely each active employee is to
 * resign, as the latest assessment scored it — "who is at risk of leaving in
 * Sales?", "why is Maria at watch?", "run a new attrition assessment".
 *
 * Runs through {@see AttritionRiskAssessor}, the screen's own path; everything
 * shared with the other predictive surfaces is {@see PredictiveModule}.
 *
 * **Pay is never discussed.** An organisation's own model may read it, and the
 * page shows it to those who may see the page, but the assistant withholds pay from
 * everybody (ADR 0027): its value is never sent, and when pay moved a score, the
 * factor is left out and the card says only that pay moved it.
 *
 * The quarterly answers (ADR 0115) are stated as the page states them: the person
 * was told before answering that HR sees which answers moved their reading.
 */
class AttritionRiskModule extends PredictiveModule
{
    /**
     * The inputs of the model before the quarterly questions (ADR 0043, 0115), so a
     * score it made is still read against what it read.
     */
    private const EARLIER_INPUTS = [
        'employment_type', 'tenure_years', 'monthly_salary', 'ever_promoted', 'years_since_promotion',
        'overtime_hours_90d', 'absences_90d', 'lates_90d',
    ];

    /** How many factors a read names at most. */
    private const MAX_FACTORS = 5;

    public function __construct(ModelGraduation $graduation, MlClient $ml, private readonly AttritionRiskAssessor $assessor)
    {
        parent::__construct($graduation, $ml);
    }

    public function key(): string
    {
        return 'attrition-risk';
    }

    protected function surface(): string
    {
        return 'attrition';
    }

    protected function noun(): string
    {
        return 'assessment';
    }

    protected function subject(): string
    {
        return 'attrition risk';
    }

    protected function names(): array
    {
        return [
            'summary' => 'attrition_risk_summary',
            'find' => 'find_attrition_risks',
            'get' => 'get_attrition_risk',
            'status' => 'get_attrition_model_status',
            'run' => 'run_attrition_assessment',
            'delete' => 'delete_attrition_assessment',
            'train' => 'train_attrition_model',
            'switch' => 'switch_attrition_model',
        ];
    }

    public function guidance(User $user): string
    {
        return <<<'TXT'
        ATTRITION RISK — how likely each active employee is to resign, as the latest assessment scored it (0–100; tiers High risk, At watch, Stable). The model reads ten inputs: tenure and training programmes completed in the last three years, from the records, and eight questions each person may answer once a quarter with their check-in — job security, work–life balance, exhaustion, physical stress, commitment, getting the promotion they deserve, the work environment, and whether training helped. Confidence is the share of those ten on record; someone who has not answered is scored on their record alone. Promotions, attendance, recognition, leave and team mood are shown as behavioural readings beside the score, not inputs, unless the organisation's own model learned from them.
        - attrition_risk_summary for the picture; find_attrition_risks for who (by tier, department, name); get_attrition_risk for one person and what moves their score. Modelling status, training the organisation's own model and switching models have their own tools; deleting an assessment and switching the model wait for the user's confirmation.
        - A score is a statistical signal to prompt a supportive check-in. Never suggest discipline, dismissal or holding someone back because of it, never suggest telling anyone their score, and do not guess at reasons beyond the factors given. Never quote someone's quarterly answers back as accusations ("they said they are not committed"); describe them as how the job feels to them, and what could help. Pay is never discussed here.
        TXT;
    }

    /**
     * @return list<string>
     */
    public function topicTriggers(): array
    {
        return ['attrition', 'attrition risk', 'flight risk', 'at risk of leaving', 'likely to leave', 'likely to resign', 'retention risk', 'turnover risk'];
    }

    protected function runs(): Builder
    {
        return AttritionRiskRun::query();
    }

    protected function scoresOf(Model $run): HasMany
    {
        /** @var AttritionRiskRun $run */
        return $run->scores();
    }

    protected function tierColumn(): string
    {
        return 'tier';
    }

    protected function tiers(): array
    {
        return PredictionWording::RISK_TIERS;
    }

    protected function counts(Model $run): array
    {
        return ['High risk' => (int) $run->high_count, 'At watch' => (int) $run->medium_count, 'Stable' => (int) $run->low_count];
    }

    protected function headline(Model $run): array
    {
        return array_values(array_filter([
            $run->average_score !== null ? 'Average risk '.PredictionWording::score((float) $run->average_score).'/100' : null,
            $run->average_confidence !== null ? 'Average confidence '.PredictionWording::percent((float) $run->average_confidence) : null,
        ]));
    }

    protected function rowMeta(Model $score, Model $run): array
    {
        /** @var AttritionRiskScore $score */
        $raising = collect($this->factors($score))->firstWhere('direction', 'up');

        return [
            'Risk '.PredictionWording::score((float) $score->score).'/100',
            $raising !== null ? "Most raised by: {$raising['label']}" : null,
            'Confidence '.PredictionWording::percent((float) $score->confidence),
        ];
    }

    protected function detail(Model $score, Model $run, ?Model $previous): array
    {
        /** @var AttritionRiskScore $score */
        $features = $score->features ?? [];
        $factors = $this->factors($score);
        // A score from before the quarterly questions (ADR 0115) was made by a model
        // that read other inputs: its features carry an employment type, its readings
        // no kind. Each score is measured against its own model's inputs.
        $current = ! array_key_exists('employment_type', $features)
            || collect($score->explanation['indicators'] ?? [])->contains(fn (mixed $r): bool => is_array($r) && isset($r['kind']));
        $inputs = $current ? AttritionRiskAssessor::KEY_FEATURES : self::EARLIER_INPUTS;
        $recorded = collect($inputs)->filter(fn (string $key): bool => array_key_exists($key, $features));
        $unanswered = $current && collect(CheckInPulseQuestions::keys())->every(fn (string $key): bool => ! array_key_exists($key, $features));
        $missing = collect($inputs)
            ->reject(fn (string $key): bool => array_key_exists($key, $features) || in_array($key, PredictionWording::WITHHELD_INPUTS, true)
                || ($unanswered && in_array($key, CheckInPulseQuestions::keys(), true)))
            ->map(fn (string $key): ?string => PredictionWording::attritionFactor($key))
            ->filter();
        $payMoved = collect($score->factors ?? [])->contains(fn (mixed $f): bool => is_array($f) && in_array($f['feature'] ?? null, PredictionWording::WITHHELD_INPUTS, true));

        return [
            'Risk '.PredictionWording::score((float) $score->score).'/100 — '.(PredictionWording::RISK_TIERS[$score->tier] ?? $score->tier).': '.(PredictionWording::RISK_MEANING[$score->tier] ?? ''),
            'Confidence '.PredictionWording::percent((float) $score->confidence).' — '.$recorded->count().' of '.count($inputs).' inputs on record',
            $factors === [] ? 'The model did not attribute this score to its inputs' : 'What moves it: '.collect($factors)->map(fn (array $f): string => $f['label'].($f['direction'] === 'up' ? ' raises it' : ' lowers it').($f['points'] !== null ? ' ('.($f['direction'] === 'up' ? '+' : '−').PredictionWording::number($f['points']).' points)' : ''))->implode('; '),
            isset($score->explanation['baseline']) ? 'A typical employee scores '.PredictionWording::score((float) $score->explanation['baseline']).'/100; each factor\'s points are measured from there' : null,
            $payMoved ? 'Pay also moved it; it is not discussed here.' : null,
            $unanswered ? 'Has not answered the quarterly questions in the last six months, so how the job feels to them is estimated as typical' : null,
            ($emotional = $this->readings($score, 'emotional'))->isNotEmpty()
                ? 'How the job feels, from their own quarterly answers: '.$emotional->implode('; ')
                : null,
            ($behavioural = $this->readings($score, 'behavioural'))->isNotEmpty()
                ? 'Behavioural indicators (they indicate how someone may feel, they do not measure it): '.$behavioural->implode('; ')
                : null,
            'Based on: '.(collect($features)->map(fn (mixed $value, string $key): ?string => PredictionWording::attritionInput($key, $value))->filter()->implode('; ') ?: 'nothing on record'),
            $missing->isNotEmpty() ? 'Not on record (estimated): '.$missing->implode(', ') : null,
            $previous !== null ? 'Previous assessment: '.PredictionWording::score((float) $previous->score).'/100 ('.(PredictionWording::RISK_TIERS[$previous->tier] ?? $previous->tier).')' : null,
        ];
    }

    protected function execute(User $user): Model
    {
        return $this->assessor->run($user, self::CHANNEL);
    }

    protected function forget(Model $run): void
    {
        /** @var AttritionRiskRun $run */
        $this->assessor->delete($run, self::CHANNEL);
    }

    /**
     * What moved a score, strongest first, without pay.
     *
     * Points (on the 0–100 risk scale) only for runs whose factors add up from a typical
     * employee (ADR 0098); an older run's what-if effects are named without them.
     *
     * @return list<array{label: string, direction: string, points: ?float}>
     */
    private function factors(AttritionRiskScore $score): array
    {
        return collect($score->factors ?? [])
            ->filter(fn (mixed $f): bool => is_array($f) && ! in_array($f['feature'] ?? null, PredictionWording::WITHHELD_INPUTS, true))
            ->sortByDesc(fn (array $f): float => abs((float) ($f['impact'] ?? 0)))
            ->take(self::MAX_FACTORS)
            ->map(fn (array $f): array => [
                'label' => PredictionWording::attritionFactor((string) ($f['feature'] ?? '')) ?? $this->label($f['label'] ?? null),
                'direction' => ($f['direction'] ?? 'up') === 'down' ? 'down' : 'up',
                'points' => isset($score->explanation['baseline']) ? round(abs((float) ($f['impact'] ?? 0)) * 100, 1) : null,
            ])
            ->values()
            ->all();
    }

    /**
     * A score's readings of one kind, as the assistant may state them. Readings stored
     * before readings had a kind were all behavioural.
     *
     * @return Collection<int, string>
     */
    private function readings(AttritionRiskScore $score, string $kind): Collection
    {
        return collect($score->explanation['indicators'] ?? [])
            ->filter(fn (mixed $r): bool => is_array($r) && ($r['kind'] ?? 'behavioural') === $kind)
            ->map(fn (array $r): ?string => PredictionWording::attritionIndicator($r))
            ->filter()
            ->values();
    }
}
