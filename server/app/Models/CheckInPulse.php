<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\CheckIns\CheckInPulseQuestions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person's answers to the quarterly questions (ADR 0115) — how their job feels,
 * in the words of the survey the attrition model learned from
 * ({@see CheckInPulseQuestions}).
 *
 * **Not confidential, and the person knows it.** Unlike a {@see CheckIn}, these go into
 * the person's own attrition-risk reading, which HR sees with the answers that moved
 * it. Every answer is optional: null is "skipped", and a row with every answer null
 * is "not this quarter".
 *
 * @property CarbonImmutable $quarter
 * @property CarbonImmutable $period the month whose check-in it was given with
 * @property CarbonImmutable $submitted_at
 */
class CheckInPulse extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'employee_id',
        'quarter',
        'period',
        'job_security',
        'work_life_balance',
        'exhaustion',
        'physical_stress',
        'commitment',
        'deserved_promotion',
        'environment_satisfaction',
        'training_useful',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'quarter' => 'immutable_date',
            'period' => 'immutable_date',
            'job_security' => 'integer',
            'work_life_balance' => 'integer',
            'exhaustion' => 'integer',
            'physical_stress' => 'integer',
            'commitment' => 'integer',
            'deserved_promotion' => 'integer',
            'environment_satisfaction' => 'integer',
            'training_useful' => 'integer',
            'submitted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * The answers given, keyed as the model reads them; skipped questions are absent.
     *
     * @return array<string, int>
     */
    public function answered(): array
    {
        return collect(CheckInPulseQuestions::keys())
            ->filter(fn (string $key): bool => $this->{$key} !== null)
            ->mapWithKeys(fn (string $key): array => [$key => (int) $this->{$key}])
            ->all();
    }
}
