<?php

namespace App\Support\CheckIns;

use App\Models\CheckIn;
use App\Models\CheckInPulse;
use App\Models\Employee;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The canonical operations behind answering a check-in (ADR 0102): what the person
 * sees, and saving their answers. The web page and the mobile API both call this,
 * so the rules live once.
 *
 * One check-in a period of the company's rhythm (ADR 0120): every day, week, two
 * weeks, month or quarter. Answering again in the same period changes that
 * period's answers rather than adding a second; a past period is never changed.
 *
 * **Six questions at most once a month.** A monthly or quarterly check-in asks all
 * six. Under a shorter rhythm, a person's first check-in of the month asks all six
 * (`full`) and the rest ask the mood alone, so a daily check-in is one tap — and
 * every month still holds everyone's full answers, which the team results and the
 * attrition model read.
 *
 * **A daily check-in opens on working days only** ({@see CheckInWorkdays}): a rest
 * day, a holiday or a day of leave asks nothing and misses nothing.
 *
 * Once a quarter a full check-in also carries the quarterly questions (ADR 0115),
 * which the attrition model reads and which — unlike the check-in's own answers —
 * HR's risk reading shows. They are asked when the quarter has none yet; skipping
 * them all records "not this quarter". Changing the check-in they were given with,
 * in its period, changes them too; nothing else does.
 *
 * **Not activity-logged, on purpose.** The log is read by administrators, and "Jane
 * checked in on the 3rd" is itself something about Jane. Who answered is as
 * confidential as what they answered (ADR 0102); only HR's settings are logged.
 */
final class CheckInWorkflow
{
    /** The months of their own full check-ins a person is shown (the `history` an older app reads). */
    public const HISTORY_MONTHS = 12;

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly CheckInWorkdays $workdays,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->tenancy->organization()?->check_ins_enabled;
    }

    /** How often the company checks in. */
    public function rhythm(): string
    {
        return CheckInPeriod::rhythm();
    }

    /** Whether the quarterly questions are asked: check-ins on, and the questions too. */
    public function pulseEnabled(): bool
    {
        $organization = $this->tenancy->organization();

        return (bool) $organization?->check_ins_enabled && (bool) $organization?->check_in_pulse_enabled;
    }

    /**
     * Save this period's answers, or change them.
     *
     * @param  array<string, mixed>  $answers  the answers the check-in asks ({@see self::asksEverything()}),
     *                                         `note`, and optionally `pulse`: the quarterly answers, each a code or null
     *
     * @throws CheckInException
     */
    public function submit(Employee $employee, array $answers): CheckIn
    {
        if (! $this->enabled()) {
            throw new CheckInException('Check-ins are turned off in this workspace.');
        }

        if ($employee->employment_status !== 'active') {
            throw new CheckInException('Only people currently employed here answer check-ins.');
        }

        if (($off = $this->offToday($employee)) !== null) {
            throw new CheckInException('Today is '.CheckInWorkdays::describe($off).', so there is no check-in. The next one opens on your next working day.');
        }

        $rhythm = $this->rhythm();
        $period = CheckInPeriod::current();
        $full = $this->asksEverything($employee);
        $values = collect(CheckInQuestions::keys())
            ->mapWithKeys(fn (string $key): array => [
                $key => $full || in_array($key, CheckInQuestions::QUICK, true) ? (int) $answers[$key] : null,
            ])
            ->all();
        $note = trim((string) ($answers['note'] ?? ''));
        $pulse = is_array($answers['pulse'] ?? null) ? $answers['pulse'] : null;
        $pulseAsked = $pulse !== null && $this->pulseAsked($employee);

        return DB::transaction(function () use ($employee, $rhythm, $period, $full, $values, $note, $pulse, $pulseAsked): CheckIn {
            $checkIn = CheckIn::query()->updateOrCreate(
                ['employee_id' => $employee->id, 'rhythm' => $rhythm, 'period' => $period->toDateString()],
                $values + [
                    'full' => $full,
                    'department_id' => $employee->department_id,
                    'note' => $note === '' ? null : $note,
                    'submitted_at' => now(),
                ],
            );

            // Asked, and answered (or skipped): this quarter's. Sent when it isn't
            // asked — an old app, a quick check-in, or a quarter answered with an
            // earlier check-in — it changes nothing.
            if ($pulseAsked) {
                CheckInPulse::query()->updateOrCreate(
                    ['employee_id' => $employee->id, 'quarter' => CheckInPeriod::quarter()->toDateString()],
                    collect(CheckInPulseQuestions::keys())
                        ->mapWithKeys(fn (string $key): array => [$key => isset($pulse[$key]) ? (int) $pulse[$key] : null])
                        ->all() + ['period' => $period->toDateString(), 'submitted_at' => now()],
                );
            }

            return $checkIn;
        });
    }

    /**
     * Whether this person's current check-in asks all six questions: always under a
     * monthly or quarterly rhythm; under a shorter one, when it was already answered
     * in full, or when nothing this month has been.
     */
    public function asksEverything(?Employee $employee): bool
    {
        $rhythm = $this->rhythm();

        if (CheckInRhythm::asksEverything($rhythm) || $employee === null) {
            return true;
        }

        $period = CheckInPeriod::current();
        $current = $this->currentCheckIn($employee);

        if ($current !== null) {
            return (bool) $current->full;
        }

        // A period belongs to the month it starts in, as Team results reads it.
        return ! CheckIn::query()
            ->where('employee_id', $employee->id)
            ->where('full', true)
            ->whereBetween('period', [$period->startOfMonth()->toDateString(), $period->endOfMonth()->toDateString()])
            ->exists();
    }

    /**
     * Whether the check-in asks the quarterly questions: it asks all six, and this
     * quarter has none yet or they were given with this period's check-in, which is
     * being changed.
     */
    public function pulseAsked(?Employee $employee): bool
    {
        if ($employee === null || ! $this->pulseEnabled() || ! $this->asksEverything($employee)) {
            return false;
        }

        $current = $this->currentPulse($employee);

        return $current === null || $current->period->equalTo(CheckInPeriod::current());
    }

    /**
     * Why today asks this person nothing — a rest day, a holiday or leave under a
     * daily rhythm — or null when the check-in is open to them.
     */
    public function offToday(?Employee $employee): ?string
    {
        if ($employee === null || $this->rhythm() !== CheckInRhythm::DAILY) {
            return null;
        }

        return $this->workdays->offReason($employee, CheckInPeriod::today());
    }

    /**
     * What the person sees: whether this period's is open, what it asks, their
     * answers so far, and their own recent periods.
     *
     * @return array<string, mixed>
     */
    public function overview(?Employee $employee): array
    {
        $rhythm = $this->rhythm();
        $period = CheckInPeriod::current();
        $current = $employee === null ? null : $this->currentCheckIn($employee);
        $off = $this->offToday($employee);
        $full = $this->asksEverything($employee);
        $slots = $this->slots($employee, $rhythm);
        $oldest = CarbonImmutable::parse($slots[0]['period']);

        $mine = $employee === null ? collect() : CheckIn::query()
            ->where('employee_id', $employee->id)
            ->where('period', '>=', min($oldest, CheckInPeriod::month()->subMonthsNoOverflow(self::HISTORY_MONTHS - 1))->toDateString())
            ->orderByDesc('period')
            ->orderByDesc('submitted_at')
            ->get();
        $byPeriod = $mine->filter(fn (CheckIn $c): bool => $c->rhythm === $rhythm)->keyBy(fn (CheckIn $c): string => $c->period->toDateString());

        return [
            'enabled' => $this->enabled(),
            'has_employee' => $employee !== null,
            'rhythm' => $rhythm,
            'rhythm_name' => CheckInRhythm::name($rhythm),
            'period' => $period->toDateString(),
            'period_end' => CheckInPeriod::end()->toDateString(),
            'period_label' => CheckInPeriod::label($period),
            // "today", "this week", … as a sentence puts the period.
            'period_noun' => CheckInRhythm::noun($rhythm),
            'days_left' => CheckInPeriod::daysLeft(),
            // Why today asks nothing, under a daily rhythm: rest_day, holiday or leave.
            'off' => $off,
            'off_label' => $off === null ? null : CheckInWorkdays::describe($off),
            // Whether this period's check-in asks all six, or the mood alone.
            'full' => $full,
            'current' => $current ? CheckInQuestions::present($current) : null,
            // Every check-in of the strip's span, any rhythm, newest first.
            'entries' => $mine->filter(fn (CheckIn $c): bool => $c->period->gte($oldest))->map(fn (CheckIn $c): array => CheckInQuestions::present($c))->values()->all(),
            // The strip of one's own periods, oldest first, each with what became of it.
            'slots' => array_map(fn (array $slot): array => $slot + [
                'status' => match (true) {
                    $byPeriod->has($slot['period']) => 'answered',
                    $slot['period'] === $period->toDateString() => $off === null ? 'open' : 'off',
                    $slot['period'] > $period->toDateString() => 'upcoming',
                    $slot['off'] !== null => 'off',
                    default => 'missed',
                },
                'mood' => $byPeriod->get($slot['period'])?->mood,
            ], $slots),
            'strip_label' => $this->stripLabel($rhythm),
            'questions' => CheckInQuestions::asked($rhythm, $full),
            // Every question, so an earlier full check-in can be read back.
            'all_questions' => CheckInQuestions::all($rhythm),
            // What an app that predates ADR 0120 reads: the last twelve months and the
            // full check-ins among them, every answer present.
            'history' => $mine
                ->filter(fn (CheckIn $c): bool => $c->full && $c->period->gte(CheckInPeriod::month()->subMonthsNoOverflow(self::HISTORY_MONTHS - 1)))
                ->map(fn (CheckIn $c): array => CheckInQuestions::present($c))
                ->values()
                ->all(),
            'months' => array_map(
                fn (CarbonImmutable $p): string => $p->toDateString(),
                array_reverse(CheckInRhythm::recent(CheckInRhythm::MONTHLY, CheckInPeriod::today(), self::HISTORY_MONTHS)),
            ),
            'pulse' => $this->pulseOverview($employee),
        ];
    }

    /** Whether this person still has this period's to answer. */
    public function due(?Employee $employee): bool
    {
        return $employee !== null
            && $employee->employment_status === 'active'
            && $this->enabled()
            && $this->currentCheckIn($employee) === null
            && $this->offToday($employee) === null;
    }

    /**
     * The periods of one's own strip, oldest first: the rhythm's span, or under a
     * daily rhythm this week and the three before it, Monday to Sunday, so the strip
     * reads as a calendar. Each day says why it asks nothing, if it doesn't.
     *
     * @return list<array{period: string, label: string, title: string, off: string|null}>
     */
    private function slots(?Employee $employee, string $rhythm): array
    {
        $today = CheckInPeriod::today();

        if ($rhythm === CheckInRhythm::DAILY) {
            $from = $today->startOfWeek(CarbonImmutable::MONDAY)->subWeeks(3);
            $to = $from->addDays(27);
            $off = $employee === null ? [] : $this->workdays->days($employee, $from, $to);
            $periods = [];

            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                $periods[] = $day;
            }
        } else {
            $periods = array_reverse(CheckInRhythm::recent($rhythm, $today));
            $off = [];
        }

        return array_map(fn (CarbonImmutable $p): array => [
            'period' => $p->toDateString(),
            'label' => CheckInRhythm::shortLabel($rhythm, $p),
            'title' => CheckInRhythm::label($rhythm, $p),
            'off' => $off[$p->toDateString()] ?? null,
        ], $periods);
    }

    /** "Your last four weeks", "Your last 12 weeks", "Your year", "Your last two years". */
    private function stripLabel(string $rhythm): string
    {
        return match ($rhythm) {
            CheckInRhythm::DAILY => 'Your last four weeks',
            CheckInRhythm::WEEKLY => 'Your last 12 weeks',
            CheckInRhythm::FORTNIGHTLY => 'Your last six months',
            CheckInRhythm::QUARTERLY => 'Your last two years',
            default => 'Your year',
        };
    }

    /**
     * The quarterly questions as the person sees them (ADR 0115): whether this
     * check-in asks them, this quarter's answers if given, and what they are told
     * before answering. A separate block, so an app that predates them reads the
     * rest unchanged.
     *
     * @return array<string, mixed>
     */
    private function pulseOverview(?Employee $employee): array
    {
        $quarter = CheckInPeriod::quarter();
        $current = $employee === null ? null : $this->currentPulse($employee);

        return [
            'enabled' => $this->pulseEnabled(),
            'ask' => $this->pulseAsked($employee),
            'quarter' => $quarter->toDateString(),
            'quarter_label' => CheckInPeriod::quarterLabel($quarter),
            'next_quarter' => $quarter->addMonthsNoOverflow(3)->toDateString(),
            'current' => $current ? CheckInPulseQuestions::present($current) : null,
            'questions' => CheckInPulseQuestions::all(),
            'purpose' => CheckInPulseQuestions::PURPOSE,
            'notice' => CheckInPulseQuestions::NOTICE,
        ];
    }

    private function currentCheckIn(Employee $employee): ?CheckIn
    {
        return CheckIn::query()
            ->where('employee_id', $employee->id)
            ->where('rhythm', $this->rhythm())
            ->whereDate('period', CheckInPeriod::current())
            ->first();
    }

    private function currentPulse(Employee $employee): ?CheckInPulse
    {
        return CheckInPulse::query()
            ->where('employee_id', $employee->id)
            ->whereDate('quarter', CheckInPeriod::quarter())
            ->first();
    }
}
