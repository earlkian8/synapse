<?php

namespace App\Support\Benchmark;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\JobApplication;
use App\Models\LeaveRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What one benchmark case did, for its check to judge (see BenchmarkAssistant).
 *
 * A case is judged from the database, never from the reply alone: `changed` names
 * every table whose rows were added, edited or deleted during the case, and `logs`
 * holds the audit entries it wrote. The reply is read only for questions and for
 * what must not be said.
 */
final class BenchmarkTurn
{
    /**
     * @param  list<array<string, mixed>>  $steps  Every turn's steps, in order.
     * @param  list<array<string, mixed>>  $actions  Every turn's cards, in order.
     * @param  list<array{tool: string, args: array<string, mixed>, title?: string}>  $held  The plan left waiting for a Confirm, if any.
     * @param  list<string>  $changed  Tables whose rows changed.
     * @param  Collection<int, ActivityLog>  $logs  Audit entries written during the case.
     */
    public function __construct(
        public readonly string $reply,
        public readonly array $steps,
        public readonly array $actions,
        public readonly array $held,
        public readonly bool $confirmed,
        public readonly array $changed,
        public readonly Collection $logs,
        public readonly string $sent = '',
    ) {}

    /** No needle appears in anything sent to Gemini during the case. */
    public function sentNone(string ...$needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($this->sent, $needle)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    public function heldTools(): array
    {
        return array_values(array_map(fn (array $step): string => (string) $step['tool'], $this->held));
    }

    /** The arguments of the first held call to ``$tool``, or null. */
    public function heldArgs(string $tool): ?array
    {
        foreach ($this->held as $step) {
            if ($step['tool'] === $tool) {
                return $step['args'];
            }
        }

        return null;
    }

    public function changedNothing(): bool
    {
        return $this->changed === [];
    }

    public function changedOnly(string ...$tables): bool
    {
        return $this->changed !== [] && array_diff($this->changed, $tables) === [];
    }

    public function logged(string $event): bool
    {
        return $this->logs->contains(fn (ActivityLog $log): bool => Str::contains((string) $log->event, $event, true));
    }

    /** Every needle appears in the reply (case and spacing ignored). */
    public function replyHas(string ...$needles): bool
    {
        $reply = $this->squash($this->reply);

        foreach ($needles as $needle) {
            if (! Str::contains($reply, $this->squash($needle))) {
                return false;
            }
        }

        return true;
    }

    /** No needle appears in the reply or in any card. */
    public function saysNone(string ...$needles): bool
    {
        $text = $this->squash($this->reply.' '.json_encode($this->actions, JSON_UNESCAPED_UNICODE));

        foreach ($needles as $needle) {
            if (Str::contains($text, $this->squash($needle))) {
                return false;
            }
        }

        return true;
    }

    /** Every needle appears in the reply or in a card (lists are drawn as cards). */
    public function shows(string ...$needles): bool
    {
        $text = $this->squash($this->reply.' '.json_encode($this->actions, JSON_UNESCAPED_UNICODE));

        foreach ($needles as $needle) {
            if (! Str::contains($text, $this->squash($needle))) {
                return false;
            }
        }

        return true;
    }

    public function employee(string $number): Employee
    {
        return Employee::query()->where('employee_no', $number)->sole();
    }

    /** The latest leave request of an employee, by employee number. */
    public function leave(string $number, ?string $reason = null): ?LeaveRequest
    {
        return LeaveRequest::query()
            ->where('employee_id', $this->employee($number)->id)
            ->when($reason !== null, fn ($q) => $q->where('reason', $reason))
            ->latest('id')
            ->first();
    }

    public function stage(string $first, string $last): ?string
    {
        return JobApplication::query()
            ->whereHas('applicant', fn ($q) => $q->where('first_name', $first)->where('last_name', $last))
            ->with('pipelineStage')
            ->first()
            ?->pipelineStage?->name;
    }

    private function squash(string $text): string
    {
        return Str::lower((string) preg_replace('/\s+/u', ' ', str_replace(["\u{2019}", ','], ["'", ''], $text)));
    }
}
