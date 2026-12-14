<?php

namespace App\Support\CheckIns;

use App\Support\OrganizationClock;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;

/**
 * The check-in that is open now (ADR 0102, 0120): the period of the company's
 * rhythm ({@see CheckInRhythm}) that today falls in, on the organisation's clock —
 * so a check-in answered at 11 pm on the 31st in Manila counts for that month,
 * whatever the server's clock says. A period is named by its first day.
 */
final class CheckInPeriod
{
    /** Today on the organisation's clock. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(OrganizationClock::today());
    }

    /** How often the bound organisation checks in. */
    public static function rhythm(): string
    {
        return CheckInRhythm::of(app(Tenancy::class)->organization()?->check_in_rhythm);
    }

    /** The current period's first day. */
    public static function current(): CarbonImmutable
    {
        return CheckInRhythm::startOf(self::rhythm(), self::today());
    }

    /** The current period's last day. */
    public static function end(): CarbonImmutable
    {
        return CheckInRhythm::endOf(self::rhythm(), self::current());
    }

    /** The current month's first day: the window the attrition model's climate is read over. */
    public static function month(): CarbonImmutable
    {
        return self::today()->startOfMonth();
    }

    /**
     * The last `$count` periods of the company's rhythm, newest first, ending with
     * the current one.
     *
     * @return list<CarbonImmutable>
     */
    public static function recent(int $count): array
    {
        return CheckInRhythm::recent(self::rhythm(), self::today(), $count);
    }

    /**
     * A `YYYY-MM` or `YYYY-MM-DD` value as the start of its period of `$rhythm`, or
     * null when it is neither.
     */
    public static function parse(?string $value, string $rhythm = CheckInRhythm::MONTHLY): ?CarbonImmutable
    {
        if ($value === null || ! preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', strlen($value) === 7 ? "{$value}-01" : $value);
        } catch (\Throwable) {
            return null;
        }

        return $date === false || $date === null ? null : CheckInRhythm::startOf($rhythm, $date);
    }

    /**
     * The current quarter's first day, on the organisation's clock — when the
     * quarterly questions (ADR 0115) come round again.
     */
    public static function quarter(): CarbonImmutable
    {
        return self::today()->startOfQuarter();
    }

    /** "October–December 2026". */
    public static function quarterLabel(CarbonImmutable $quarter): string
    {
        return CheckInRhythm::label(CheckInRhythm::QUARTERLY, $quarter);
    }

    /** The current period as people read it: "December 2026", "Week of 14 December 2026", … */
    public static function label(?CarbonImmutable $period = null): string
    {
        return CheckInRhythm::label(self::rhythm(), $period ?? self::current());
    }

    /** The days left to answer the current period's, counting today. */
    public static function daysLeft(): int
    {
        return (int) self::today()->diffInDays(self::end()) + 1;
    }
}
