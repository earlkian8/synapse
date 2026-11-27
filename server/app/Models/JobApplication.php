<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Recruitment\CandidateEmails;
use Database\Factories\JobApplicationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class JobApplication extends Model
{
    /** @use HasFactory<JobApplicationFactory> */
    use BelongsToOrganization, HasFactory;

    /**
     * How long an open application may sit untouched before it counts as stalled.
     */
    public const STALL_DAYS = 14;

    protected $fillable = [
        'organization_id',
        'job_posting_id',
        'applicant_id',
        'recruitment_pipeline_stage_id',
        'rating',
        'expected_salary',
        'expected_salary_period',
        'cover_note',
        'rejected_reason',
        'screening_answers',
        'hired_employee_id',
        'applied_at',
        'decided_at',
    ];

    /**
     * Whether the next stage change emails the candidate (ADR 0109). Set by
     * whoever moves them — {@see moveTo()}, {@see rejectWith()}, the hire bridge
     * — and back on once the change is saved, so one quiet move never silences
     * the next.
     */
    public bool $notifyCandidate = true;

    /** Set once the candidate has been emailed about the latest stage change. */
    public bool $candidateEmailed = false;

    /**
     * An expected salary always says what it is per (ADR 0091). Given without
     * a period — the careers form, which asks in the posting's terms, or the
     * assistant — it takes the posting's pay period; cleared, it loses it.
     */
    protected static function booted(): void
    {
        static::saving(function (JobApplication $application): void {
            if ($application->expected_salary === null) {
                $application->expected_salary_period = null;
            } elseif ($application->expected_salary_period === null) {
                $application->expected_salary_period = $application->jobPosting?->salary_period ?? 'monthly';
            }
        });

        // Every stage change, however it was made, may tell the candidate
        // (ADR 0109). A new application is told explicitly by whoever took it
        // in, so factories and seeders never send mail.
        static::updated(function (JobApplication $application): void {
            $notify = $application->notifyCandidate;
            $application->notifyCandidate = true;

            if (! $application->wasChanged('recruitment_pipeline_stage_id')) {
                return;
            }

            $application->unsetRelation('pipelineStage');
            $from = RecruitmentPipelineStage::query()->find($application->getOriginal('recruitment_pipeline_stage_id'));

            CandidateEmails::stageReached($application, $from, $notify);
        });
    }

    /**
     * The expected salary as a reader would say it — "₱30,000 a month" — or
     * null when none was given.
     */
    public function expectedSalaryLabel(): ?string
    {
        return $this->expected_salary === null
            ? null
            : JobPosting::money($this->expected_salary, $this->expected_salary, $this->expected_salary_period);
    }

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'expected_salary' => 'decimal:2',
            'applied_at' => 'datetime',
            'decided_at' => 'datetime',
            'ai_insights' => 'array',
            'screening_answers' => 'array',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────────────

    /**
     * @return BelongsTo<JobPosting, $this>
     */
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    /**
     * @return BelongsTo<Applicant, $this>
     */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    /**
     * Where this application currently sits in its posting's pipeline.
     *
     * @return BelongsTo<RecruitmentPipelineStage, $this>
     */
    public function pipelineStage(): BelongsTo
    {
        return $this->belongsTo(RecruitmentPipelineStage::class, 'recruitment_pipeline_stage_id');
    }

    /**
     * The employee created when this application was hired, if any.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function hiredEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'hired_employee_id');
    }

    /**
     * @return HasMany<Interview, $this>
     */
    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Whether this application has been converted into an employee.
     */
    public function isHired(): bool
    {
        return $this->pipelineStage?->kind === 'won' && $this->hired_employee_id !== null;
    }

    /**
     * Whether the application is still active in the pipeline.
     */
    public function isOpen(): bool
    {
        return $this->pipelineStage?->kind === 'open';
    }

    /**
     * Move the application to an open (non-terminal) stage of its own pipeline,
     * clearing any earlier decision (a rejected candidate brought back into the
     * pipeline is no longer rejected). The one place a forward/lateral stage move
     * happens, so the board, the public flow and the assistant can never drift
     * apart. Hiring and rejecting are dedicated actions with their own side
     * effects — see {@see rejectWith()} and `App\Support\ApplicantHirer`.
     *
     * The candidate is emailed about it unless `$notifyCandidate` is false or
     * {@see CandidateEmails} has a reason not to.
     */
    public function moveTo(RecruitmentPipelineStage $stage, bool $notifyCandidate = true): void
    {
        if ($stage->kind !== 'open') {
            throw new InvalidArgumentException('moveTo() only accepts an open-kind stage — use rejectWith() or the hire action instead.');
        }

        if ($stage->recruitment_pipeline_id !== $this->jobPosting->recruitment_pipeline_id) {
            throw new InvalidArgumentException('That stage belongs to a different pipeline than this application\'s posting.');
        }

        $this->withCandidateNotice($notifyCandidate, fn () => $this->update([
            'recruitment_pipeline_stage_id' => $stage->id,
            'rejected_reason' => null,
            'decided_at' => null,
        ]));
    }

    /**
     * Turn the candidate down, recording the optional reason and stamping the
     * decision. Defaults to the pipeline's primary `lost` stage when the caller
     * doesn't name one (a pipeline with several — "Rejected," "Withdrawn" — lets
     * the caller pick). The reason stays on the record: the candidate's email
     * never carries it.
     */
    public function rejectWith(?RecruitmentPipelineStage $lostStage = null, ?string $reason = null, bool $notifyCandidate = true): void
    {
        $lostStage ??= $this->jobPosting->pipeline->defaultLostStage();

        $this->withCandidateNotice($notifyCandidate, fn () => $this->update([
            'recruitment_pipeline_stage_id' => $lostStage->id,
            'rejected_reason' => $reason,
            'decided_at' => now(),
        ]));
    }

    /**
     * Run a change with the candidate's email switched on or off for it, and
     * switched back on afterwards — even when nothing changed, so a save never
     * inherits an earlier move's silence.
     *
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    public function withCandidateNotice(bool $notify, callable $change): mixed
    {
        $this->notifyCandidate = $notify;
        $this->candidateEmailed = false;

        try {
            return $change();
        } finally {
            $this->notifyCandidate = true;
        }
    }

    /**
     * How many whole days the application has been sitting in the pipeline.
     */
    public function daysInPipeline(): int
    {
        return $this->applied_at ? (int) $this->applied_at->diffInDays() : 0;
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    /**
     * Applications still in the running (not hired, not rejected).
     *
     * @param  Builder<JobApplication>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereHas('pipelineStage', fn (Builder $query) => $query->where('kind', 'open'));
    }

    /**
     * Open applications that have gone quiet — untouched past the stall
     * threshold, i.e. the ones a recruiter should chase.
     *
     * @param  Builder<JobApplication>  $query
     */
    public function scopeStalled(Builder $query, ?int $days = null): void
    {
        $query->open()->where('applied_at', '<=', now()->subDays($days ?? self::STALL_DAYS));
    }
}
