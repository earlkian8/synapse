<?php

namespace App\Support\CheckIns;

use App\Models\CheckIn;
use App\Models\Employee;
use App\Support\Notifier;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;

/**
 * The nudges a check-in gets (ADR 0102, 0120), scaled to the company's rhythm so a
 * shorter one is never a nag:
 *
 *  - **monthly** — on the 1st, that the month's is open; on the
 *    {@see self::SECOND_NUDGE_DAY}th, to whoever has not answered yet;
 *  - **quarterly** — on its first day, and on the first of its last month;
 *  - **every two weeks** — on its first day, and on its tenth (the second
 *    Wednesday);
 *  - **weekly** — on Monday only: a second note a week would be one too many;
 *  - **daily** — none. A notification every working day is noise; the app's Home
 *    and the web page show the day's check-in instead.
 *
 * All by the organisation's own date, so each goes once whatever time the daily
 * job runs. Nobody is told who has or hasn't answered; each person only hears about
 * their own.
 */
final class CheckInReminders
{
    public const SECOND_NUDGE_DAY = 20;

    public function __construct(private readonly Tenancy $tenancy) {}

    /** Send today's nudges for the bound organisation; returns how many were sent. */
    public function sendDue(): int
    {
        if (! $this->tenancy->organization()?->check_ins_enabled) {
            return 0;
        }

        $rhythm = CheckInPeriod::rhythm();
        $today = CheckInPeriod::today();
        $period = CheckInPeriod::current();
        $kind = $this->kindOf($rhythm, $period, $today);

        if ($kind === null) {
            return 0;
        }

        $answered = CheckIn::query()->where('rhythm', $rhythm)->whereDate('period', $period)->pluck('employee_id');
        // Under a rhythm shorter than a month, whoever already gave the month's six
        // is asked the mood alone.
        $answeredInFull = CheckInRhythm::asksEverything($rhythm) ? collect() : CheckIn::query()
            ->where('full', true)
            ->whereBetween('period', [$period->startOfMonth()->toDateString(), $period->endOfMonth()->toDateString()])
            ->pluck('employee_id')
            ->flip();
        $people = Employee::query()
            ->where('employment_status', 'active')
            ->whereNotIn('id', $answered)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->with('user')
            ->get();

        $sent = 0;

        foreach ($people as $employee) {
            if (! $employee->user->can('check-ins.respond')) {
                continue;
            }

            $quick = $answeredInFull->has($employee->id);
            $sent += Notifier::toUser(
                $employee->user,
                $this->title($rhythm, $period, $kind),
                ($quick ? 'One question: how work is going.' : 'Six quick questions about how work is going.')
                    .' Your answers are confidential: no one at the company sees them, only results for groups of five or more.',
                url: '/check-ins/me',
                category: 'check-ins',
            );
        }

        return $sent;
    }

    /** "open", "nudge", or null when today sends nothing. */
    private function kindOf(string $rhythm, CarbonImmutable $period, CarbonImmutable $today): ?string
    {
        $day = (int) $period->diffInDays($today);

        return match ($rhythm) {
            CheckInRhythm::MONTHLY => match ($today->day) {
                1 => 'open',
                self::SECOND_NUDGE_DAY => 'nudge',
                default => null,
            },
            CheckInRhythm::QUARTERLY => match (true) {
                $day === 0 => 'open',
                $today->equalTo($period->addMonthsNoOverflow(2)) => 'nudge',
                default => null,
            },
            CheckInRhythm::FORTNIGHTLY => match ($day) {
                0 => 'open',
                9 => 'nudge',
                default => null,
            },
            CheckInRhythm::WEEKLY => $day === 0 ? 'open' : null,
            default => null,
        };
    }

    /**
     * "Your December check-in is open", "A minute for your December check-in?",
     * "This week’s check-in is open", "Your 14–27 December check-in is open", …
     */
    private function title(string $rhythm, CarbonImmutable $period, string $kind): string
    {
        $name = match ($rhythm) {
            CheckInRhythm::MONTHLY => $period->format('F'),
            CheckInRhythm::QUARTERLY => $period->format('F').'–'.$period->addMonthsNoOverflow(2)->format('F'),
            CheckInRhythm::FORTNIGHTLY => str_replace(' '.$period->format('Y'), '', CheckInRhythm::label($rhythm, $period)),
            default => null,
        };

        if ($name === null) {
            return $kind === 'open' ? 'This week’s check-in is open' : 'A minute for this week’s check-in?';
        }

        return $kind === 'open' ? "Your {$name} check-in is open" : "A minute for your {$name} check-in?";
    }
}
