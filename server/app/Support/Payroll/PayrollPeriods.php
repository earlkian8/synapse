<?php

namespace App\Support\Payroll;

use Carbon\CarbonImmutable;

/**
 * The pay periods a schedule cuts the calendar into (ADR 0118), what a run over
 * a period is paid on, and how much of a month's government contributions it
 * carries.
 *
 *  - twice a month: the 1st to the cut-off day (the 15th by default), then the
 *    day after it to the month's end;
 *  - monthly: the calendar month;
 *  - weekly: seven days ending on the chosen weekday.
 *
 * A run may cover any dates HR chooses; these only suggest them, and decide the
 * contribution share from the day the run ends.
 */
final readonly class PayrollPeriods
{
    public function __construct(private PayrollRules $rules) {}

    /**
     * The period a day falls in.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function containing(CarbonImmutable $day): array
    {
        $day = $day->startOfDay();

        return match ($this->rules->frequency) {
            'monthly' => [$day->startOfMonth(), $day->endOfMonth()->startOfDay()],
            'weekly' => $this->week($day),
            default => $day->day <= $this->cutoff($day)
                ? [$day->startOfMonth(), $day->setDay($this->cutoff($day))]
                : [$day->setDay($this->cutoff($day) + 1), $day->endOfMonth()->startOfDay()],
        };
    }

    /**
     * The period before the one a day falls in.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function before(CarbonImmutable $day): array
    {
        return $this->containing($this->containing($day)[0]->subDay());
    }

    /**
     * A period as Payroll writes it: "Dec 1 – 15, 2026", "Nov 26 – Dec 10,
     * 2026", "Dec 16, 2026 – Jan 15, 2027".
     */
    public static function label(CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($start->isSameMonth($end)) {
            return $start->format('M j').' – '.$end->format('j, Y');
        }

        return $start->isSameYear($end)
            ? $start->format('M j').' – '.$end->format('M j, Y')
            : $start->format('M j, Y').' – '.$end->format('M j, Y');
    }

    /** The day a run over a period is paid. */
    public function payDate(CarbonImmutable $end): CarbonImmutable
    {
        return $end->addDays($this->rules->payDayLag);
    }

    /**
     * The share of a month's contributions a run ending on this day carries:
     * spread over the month's runs (`split`), or all on its last run (`last`).
     */
    public function contributionShare(CarbonImmutable $end): float
    {
        $last = match ($this->rules->frequency) {
            'monthly' => true,
            'weekly' => $end->addDays(7)->month !== $end->month,
            default => $end->day > $this->cutoff($end),
        };

        if ($this->rules->contributionTiming === 'last') {
            return $last ? 1.0 : 0.0;
        }

        return round(1 / $this->rules->runsPerMonth(), 4);
    }

    /** The first half's last day, never past a short month's end. */
    private function cutoff(CarbonImmutable $day): int
    {
        return min($this->rules->firstCutoffDay, $day->daysInMonth - 1);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function week(CarbonImmutable $day): array
    {
        $ahead = ($this->rules->weekEndsOn - $day->dayOfWeekIso + 7) % 7;
        $end = $day->addDays($ahead);

        return [$end->subDays(6), $end];
    }
}
