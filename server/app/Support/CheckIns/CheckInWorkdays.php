<?php

namespace App\Support\CheckIns;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Support\Attendance\ResolvedShift;
use App\Support\Attendance\ShiftResolver;
use App\Support\HolidayCalendar;
use Carbon\CarbonImmutable;

/**
 * Which days a daily check-in opens for one person (ADR 0120): the days they are
 * expected at work. Read from the same places Attendance reads them, so the two
 * never disagree:
 *
 *  - their shift ({@see ShiftResolver}: roster, assignment, department, site,
 *    company, else Monday to Friday) — a rest day asks nothing;
 *  - a non-working holiday kept where they are based ({@see HolidayCalendar});
 *  - a whole day of approved leave. A half day still asks: they worked.
 *
 * A day that asks nothing is not a missed check-in either.
 */
final class CheckInWorkdays
{
    public const REST_DAY = 'rest_day';

    public const HOLIDAY = 'holiday';

    public const LEAVE = 'leave';

    public function __construct(private readonly ShiftResolver $shifts) {}

    /** Why `$date` asks nothing of this person, or null when it is a working day. */
    public function offReason(Employee $employee, CarbonImmutable $date): ?string
    {
        return $this->days($employee, $date, $date)[$date->toDateString()];
    }

    /**
     * Every day of an inclusive range, keyed "Y-m-d": null for a working day, else
     * why it is not one. A fixed number of queries, however long the range.
     *
     * @return array<string, string|null>
     */
    public function days(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $shifts = $this->shifts->forMany(collect([$employee]), $from->toDateString(), $to->toDateString())[$employee->id] ?? [];
        $holidays = array_flip(HolidayCalendar::datesInRange($from, $to, HolidayCalendar::siteOf($employee)));
        $leave = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->where('is_half_day', false)
            ->whereDate('start_date', '<=', $to->toDateString())
            ->whereDate('end_date', '>=', $from->toDateString())
            ->get(['start_date', 'end_date']);

        $days = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $shift = $shifts[$date] ?? ResolvedShift::fallback($date);

            $days[$date] = match (true) {
                ! $shift->isWorkingDay => self::REST_DAY,
                isset($holidays[$date]) => self::HOLIDAY,
                $leave->contains(fn (LeaveRequest $l): bool => $l->start_date->toDateString() <= $date && $l->end_date->toDateString() >= $date) => self::LEAVE,
                default => null,
            };
        }

        return $days;
    }

    /** "your rest day", "a holiday", "a day of leave for you". */
    public static function describe(string $reason): string
    {
        return match ($reason) {
            self::HOLIDAY => 'a holiday',
            self::LEAVE => 'a day of leave for you',
            default => 'your rest day',
        };
    }
}
