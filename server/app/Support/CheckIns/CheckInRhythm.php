<?php

namespace App\Support\CheckIns;

use Carbon\CarbonImmutable;

/**
 * How often a company checks in (ADR 0120), and how each rhythm divides the
 * calendar. A period is named by its first day:
 *
 *  - **daily** — the day itself;
 *  - **weekly** — Monday to Sunday;
 *  - **fortnightly** — two weeks from a Monday, counted from a fixed Monday so the
 *    same two weeks belong together whenever they are asked about;
 *  - **monthly** — the calendar month (the default, and every check-in before ADR
 *    0120);
 *  - **quarterly** — January–March, April–June, July–September, October–December.
 *
 * The same five also serve as the windows Team results are read over, so a week
 * means the same Monday-to-Sunday everywhere.
 *
 * Every date here is a day on the organisation's clock ({@see CheckInPeriod}); this
 * class never reads a clock itself.
 */
final class CheckInRhythm
{
    public const DAILY = 'daily';

    public const WEEKLY = 'weekly';

    public const FORTNIGHTLY = 'fortnightly';

    public const MONTHLY = 'monthly';

    public const QUARTERLY = 'quarterly';

    /** Shortest first. */
    public const ALL = [self::DAILY, self::WEEKLY, self::FORTNIGHTLY, self::MONTHLY, self::QUARTERLY];

    public const DEFAULT = self::MONTHLY;

    /** The Monday fortnights are counted from. */
    private const FORTNIGHT_EPOCH = '2024-01-01';

    /** How many periods a strip of one's own check-ins, or a trend, shows. */
    private const SPAN = [
        self::DAILY => 14,
        self::WEEKLY => 12,
        self::FORTNIGHTLY => 12,
        self::MONTHLY => 12,
        self::QUARTERLY => 8,
    ];

    public static function isValid(?string $rhythm): bool
    {
        return in_array($rhythm, self::ALL, true);
    }

    /** A stored value as a rhythm, monthly when it is not one. */
    public static function of(?string $rhythm): string
    {
        return self::isValid($rhythm) ? $rhythm : self::DEFAULT;
    }

    /**
     * Whether every check-in asks all six questions. Monthly and quarterly ones do;
     * shorter rhythms ask them with a person's first check-in of the month, and the
     * mood alone the rest of the time, so nobody answers six questions every day.
     */
    public static function asksEverything(string $rhythm): bool
    {
        return in_array($rhythm, [self::MONTHLY, self::QUARTERLY], true);
    }

    /** The first day of the period `$date` falls in. */
    public static function startOf(string $rhythm, CarbonImmutable $date): CarbonImmutable
    {
        $day = $date->startOfDay();

        return match ($rhythm) {
            self::DAILY => $day,
            self::WEEKLY => $day->startOfWeek(CarbonImmutable::MONDAY),
            self::FORTNIGHTLY => self::fortnightOf($day),
            self::QUARTERLY => $day->startOfQuarter(),
            default => $day->startOfMonth(),
        };
    }

    /** The last day of the period that starts on `$start`. */
    public static function endOf(string $rhythm, CarbonImmutable $start): CarbonImmutable
    {
        return self::next($rhythm, $start)->subDay();
    }

    /** The first day of the period after the one starting on `$start`. */
    public static function next(string $rhythm, CarbonImmutable $start): CarbonImmutable
    {
        return match ($rhythm) {
            self::DAILY => $start->addDay(),
            self::WEEKLY => $start->addWeek(),
            self::FORTNIGHTLY => $start->addWeeks(2),
            self::QUARTERLY => $start->addMonthsNoOverflow(3),
            default => $start->addMonthNoOverflow(),
        };
    }

    /** The first day of the period before the one starting on `$start`. */
    public static function previous(string $rhythm, CarbonImmutable $start): CarbonImmutable
    {
        return match ($rhythm) {
            self::DAILY => $start->subDay(),
            self::WEEKLY => $start->subWeek(),
            self::FORTNIGHTLY => $start->subWeeks(2),
            self::QUARTERLY => $start->subMonthsNoOverflow(3),
            default => $start->subMonthNoOverflow(),
        };
    }

    /**
     * The last `$count` periods, newest first, ending with the one `$through` starts.
     *
     * @return list<CarbonImmutable>
     */
    public static function recent(string $rhythm, CarbonImmutable $through, ?int $count = null): array
    {
        $periods = [self::startOf($rhythm, $through)];

        for ($i = 1; $i < ($count ?? self::span($rhythm)); $i++) {
            $periods[] = self::previous($rhythm, $periods[$i - 1]);
        }

        return $periods;
    }

    /** How many periods a strip or a trend shows. */
    public static function span(string $rhythm): int
    {
        return self::SPAN[$rhythm] ?? 12;
    }

    /** Shortest is 0. */
    public static function rank(string $rhythm): int
    {
        return (int) array_search($rhythm, self::ALL, true);
    }

    /**
     * "Monday, 14 December 2026", "Week of 14 December 2026", "14–27 December 2026",
     * "December 2026", "October–December 2026".
     */
    public static function label(string $rhythm, CarbonImmutable $start): string
    {
        return match ($rhythm) {
            self::DAILY => $start->format('l, j F Y'),
            self::WEEKLY => 'Week of '.$start->format('j F Y'),
            self::FORTNIGHTLY => self::range($start, self::endOf($rhythm, $start)),
            self::QUARTERLY => $start->format('F').'–'.$start->addMonthsNoOverflow(2)->format('F Y'),
            default => $start->format('F Y'),
        };
    }

    /** A period in a few characters, for a strip of them: "14", "14 Dec", "Dec", "Q4". */
    public static function shortLabel(string $rhythm, CarbonImmutable $start): string
    {
        return match ($rhythm) {
            self::DAILY => $start->format('j'),
            self::WEEKLY, self::FORTNIGHTLY => $start->format('j M'),
            self::QUARTERLY => 'Q'.$start->quarter,
            default => $start->format('M'),
        };
    }

    /**
     * The period as a question puts it: "today", "this week", "these two weeks",
     * "this month", "this quarter".
     */
    public static function noun(string $rhythm): string
    {
        return match ($rhythm) {
            self::DAILY => 'today',
            self::WEEKLY => 'this week',
            self::FORTNIGHTLY => 'these two weeks',
            self::QUARTERLY => 'this quarter',
            default => 'this month',
        };
    }

    /** The choice as HR sees it: "Every day", "Every week", … */
    public static function name(string $rhythm): string
    {
        return match ($rhythm) {
            self::DAILY => 'Every day',
            self::WEEKLY => 'Every week',
            self::FORTNIGHTLY => 'Every two weeks',
            self::QUARTERLY => 'Every quarter',
            default => 'Every month',
        };
    }

    /** "daily", "weekly", "fortnightly", "monthly", "quarterly". */
    public static function adjective(string $rhythm): string
    {
        return $rhythm;
    }

    /** A results window by its unit: "Day", "Week", "Two weeks", "Month", "Quarter". */
    public static function unit(string $rhythm): string
    {
        return match ($rhythm) {
            self::DAILY => 'Day',
            self::WEEKLY => 'Week',
            self::FORTNIGHTLY => 'Two weeks',
            self::QUARTERLY => 'Quarter',
            default => 'Month',
        };
    }

    /**
     * Every rhythm as HR chooses between them.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (string $rhythm): array => ['value' => $rhythm, 'label' => self::name($rhythm)], self::ALL);
    }

    /**
     * The windows Team results can be read over under a rhythm: none shorter than the
     * rhythm itself (a weekly check-in has nothing to say about a single day), and
     * two weeks only when that is the rhythm.
     *
     * @return list<string>
     */
    public static function windowsFor(string $rhythm): array
    {
        return array_values(array_filter(
            self::ALL,
            fn (string $window): bool => self::rank($window) >= self::rank($rhythm)
                && ($window !== self::FORTNIGHTLY || $rhythm === self::FORTNIGHTLY),
        ));
    }

    /**
     * The window Team results open on: the month, unless the company checks in
     * quarterly. A month holds everyone's full check-in under any shorter rhythm,
     * so it is the window every measure can be shown for.
     */
    public static function defaultWindow(string $rhythm): string
    {
        return $rhythm === self::QUARTERLY ? self::QUARTERLY : self::MONTHLY;
    }

    /** "14–27 December 2026"; "23 November – 6 December 2026"; "28 December 2026 – 10 January 2027". */
    private static function range(CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($start->year !== $end->year) {
            return $start->format('j F Y').' – '.$end->format('j F Y');
        }

        if ($start->month !== $end->month) {
            return $start->format('j F').' – '.$end->format('j F Y');
        }

        return $start->format('j').'–'.$end->format('j F Y');
    }

    private static function fortnightOf(CarbonImmutable $day): CarbonImmutable
    {
        $monday = $day->startOfWeek(CarbonImmutable::MONDAY);
        $epoch = CarbonImmutable::parse(self::FORTNIGHT_EPOCH);
        $weeks = (int) floor($epoch->diffInDays($monday, false) / 7);

        return $monday->subWeeks(((($weeks % 2) + 2) % 2));
    }
}
