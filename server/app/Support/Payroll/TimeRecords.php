<?php

namespace App\Support\Payroll;

use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Queries\AttendanceRangeQuery;
use App\Support\OrganizationClock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Daily time records (DTR) for a pay period (ADR 0122): each person's every
 * day, with the morning's and the afternoon's arrival and departure, the time
 * worked, and the minutes late, under and over — the paper a person signs and
 * HR files with the payroll.
 *
 * Read from the same day matrix Payroll pays from ({@see AttendanceRangeQuery},
 * ADR 0118), so a DTR never disagrees with the payslip it backs: the status
 * and every minute are the saved day's. What the matrix does not carry — the
 * punches — is read here, and only to place the day's times in its columns.
 *
 * **Morning and afternoon.** The day's punches are played into the stretches
 * the person was on the clock ({@see sessions()}), and those are split into a
 * morning and an afternoon at the shift's midpoint — between its two segments
 * when it has a lunch gap, the middle of the shift when it has one, noon when
 * there is none ({@see splitPoint()}). A day worked straight through has an
 * arrival in the morning and a departure in the afternoon and nothing between;
 * a coffee break besides lunch is named in the remarks ({@see split()}).
 *
 * Times are read on the clock the day was judged on (ADR 0079): a site's own,
 * or the company's. A time on another calendar day than the work date — a
 * night shift's clock-out — carries its day offset.
 */
class TimeRecords
{
    /** A DTR covers a pay period at most: the longest a regular run may be. */
    public const MAX_DAYS = PayrollRun::MAX_PERIOD_DAYS;

    /** The most people one downloaded file holds, so it is written in one request. */
    public const MAX_PEOPLE_PER_FILE = 150;

    /** A day's status as the DTR names it. */
    public const STATUS_LABELS = [
        'present' => 'Present',
        'late' => 'Late',
        'undertime' => 'Undertime',
        'half_day' => 'Half day',
        'absent' => 'Absent',
        'on_leave' => 'On leave',
        'day_off' => 'Rest day',
        'holiday' => 'Holiday',
        'incomplete' => 'Incomplete',
    ];

    /** Noon, in minutes: the split when the day has no shift to split. */
    private const NOON = 720;

    public function __construct(
        private readonly AttendanceRangeQuery $range = new AttendanceRangeQuery,
        private readonly PayrollRoster $roster = new PayrollRoster,
    ) {}

    /**
     * Who has a DTR for [from, to]: everybody employed on any of its days
     * ({@see PayrollRoster::employedBetween()}), optionally in one department
     * or matching a search, by surname.
     *
     * @return Builder<Employee>
     */
    public function people(string $from, string $to, ?int $department = null, string $search = ''): Builder
    {
        return $this->roster->employedBetween($from, $to)
            ->when($department, fn (Builder $q) => $q->where('department_id', $department))
            ->when(trim($search) !== '', fn (Builder $q) => $q->search($search))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id');
    }

    /**
     * Each person's DTR for [from, to], in the order given.
     *
     * @param  Collection<int, Employee>  $employees
     * @return list<array<string, mixed>>
     */
    public function for(Collection $employees, string $from, string $to): array
    {
        if ($employees->isEmpty()) {
            return [];
        }

        $employees = (new EloquentCollection($employees->values()->all()))
            ->loadMissing(['department:id,name', 'position:id,title']);

        $records = $this->recordsWithPunches($employees->pluck('id')->all(), $from, $to);
        $zone = OrganizationClock::timezone();

        return $this->range->forEmployees($employees, $from, $to)
            ->map(fn (array $row): array => $this->card($row['employee'], $row['cells'], $records, $zone))
            ->values()
            ->all();
    }

    /**
     * One person's DTR for [from, to].
     *
     * @return array<string, mixed>
     */
    public function forEmployee(Employee $employee, string $from, string $to): array
    {
        return $this->for(collect([$employee]), $from, $to)[0];
    }

    /**
     * "Dec 1 – 15, 2026" — the period as the payroll writes it.
     */
    public static function periodLabel(string $from, string $to): string
    {
        return PayrollPeriods::label(CarbonImmutable::parse($from), CarbonImmutable::parse($to));
    }

    // ── One person ───────────────────────────────────────────────────────────

    /**
     * @param  list<array<string, mixed>>  $cells
     * @param  Collection<string, AttendanceRecord>  $records  keyed "employee_id|Y-m-d"
     * @return array<string, mixed>
     */
    private function card(Employee $employee, array $cells, Collection $records, string $organizationZone): array
    {
        $days = array_map(
            fn (array $cell): array => $this->day($cell, $records->get($employee->id.'|'.$cell['date']), $organizationZone),
            $cells,
        );

        // A day judged on a site's own clock says so once, at the top.
        $zones = collect($days)->pluck('timezone')->filter()->unique()->values();

        return [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->full_name,
                'employee_no' => $employee->employee_no,
                'department' => $employee->department?->name,
                'position' => $employee->position?->title,
                'initials' => $employee->initials(),
                'photo' => $employee->photo_url,
            ],
            'schedule' => $this->usualShift($cells),
            'timezone' => $zones->first(fn (string $zone): bool => $zone !== $organizationZone),
            'days' => $days,
            'totals' => $this->totals($days),
        ];
    }

    /**
     * One row of the DTR.
     *
     * @param  array<string, mixed>  $cell  A day of {@see AttendanceRangeQuery}.
     * @return array<string, mixed>
     */
    private function day(array $cell, ?AttendanceRecord $record, string $organizationZone): array
    {
        $date = CarbonImmutable::parse($cell['date']);
        $zone = filled($cell['timezone'] ?? null) ? (string) $cell['timezone'] : $organizationZone;
        $midnight = CarbonImmutable::parse($cell['date'], $zone)->startOfDay();

        $sessions = $record === null ? [] : self::sessions(
            $record->punches->map(fn (AttendancePunch $p): array => [
                'type' => $p->type,
                'minute' => self::minuteOf($p->punched_at, $midnight),
            ])->all(),
            $record->first_in_at === null ? null : self::minuteOf($record->first_in_at, $midnight),
            $record->last_out_at === null ? null : self::minuteOf($record->last_out_at, $midnight),
        );

        $shift = self::shiftSegments($record?->rules['segments'] ?? []);
        $split = self::split($sessions, self::splitPoint($shift));

        $times = [];
        foreach (['am_in', 'am_out', 'pm_in', 'pm_out'] as $slot) {
            $times[$slot] = $split[$slot] === null ? null : self::clock($split[$slot]);
        }

        $overtime = (int) $cell['overtime_minutes'];
        $approved = (int) $cell['approved_overtime_minutes'];

        // Today, clocked in and not out yet: the day is still going, not a
        // clock-out that was missed.
        $open = $cell['status'] === 'incomplete'
            && $sessions !== []
            && end($sessions)[1] === null
            && $cell['date'] === CarbonImmutable::now($zone)->toDateString();

        return [
            'date' => $cell['date'],
            'day' => (int) $date->format('j'),
            'weekday' => $date->format('D'),
            'status' => $cell['status'],
            'is_future' => (bool) $cell['is_future'],
            'is_open' => $open,
            'times' => $times,
            // For the day strip: minutes from the work date's midnight.
            'sessions' => $sessions,
            'shift' => $shift,
            'worked_minutes' => (int) $cell['worked_minutes'],
            'late_minutes' => (int) $cell['late_minutes'],
            'undertime_minutes' => (int) $cell['undertime_minutes'],
            'overtime_minutes' => $overtime,
            'approved_overtime_minutes' => $approved,
            'remarks' => $this->remarks($cell, $record, $split['breaks'], $open),
            'timezone' => filled($cell['timezone'] ?? null) ? (string) $cell['timezone'] : null,
        ];
    }

    /**
     * What the day was, in a few words — the column a reader checks first on a
     * day with no times.
     *
     * @param  array<string, mixed>  $cell
     * @param  list<array{0: int, 1: int}>  $breaks
     */
    private function remarks(array $cell, ?AttendanceRecord $record, array $breaks, bool $open = false): string
    {
        if ($cell['is_future']) {
            return '';
        }

        $flags = $cell['flags'] ?? [];
        $holiday = $cell['holiday'] ?? null;
        $leave = $cell['leave'] ?? null;
        $notes = [];

        $notes[] = match ($cell['status']) {
            'absent' => 'Absent',
            'day_off' => 'Rest day',
            'holiday' => $holiday ?: 'Holiday',
            'on_leave' => match (true) {
                (bool) ($leave['half_day'] ?? false) => 'Half-day leave',
                ($leave['paid'] ?? true) === false => 'Unpaid leave',
                default => 'On leave',
            },
            'half_day' => 'Half day',
            'incomplete' => $open ? 'Still clocked in' : 'No clock-out',
            default => null,
        };

        if ($holiday && in_array($cell['status'], AttendanceRecord::PRESENT_STATUSES, true)) {
            $notes[] = "Worked on {$holiday}";
        } elseif (in_array('rest_day_worked', $flags, true)) {
            $notes[] = 'Worked a rest day';
        }

        if ($cell['overtime_minutes'] > $cell['approved_overtime_minutes']) {
            $notes[] = $cell['approved_overtime_minutes'] > 0
                ? 'Some overtime awaits approval'
                : 'Overtime awaits approval';
        }

        foreach ($breaks as [$start, $end]) {
            $notes[] = 'Break '.self::twelveHour($start).'–'.self::twelveHour($end);
        }

        if (in_array('auto_closed', $flags, true)) {
            $notes[] = 'Clock-out written automatically';
        }

        if ($record?->is_manual) {
            $notes[] = 'Entered by HR';
        }

        return implode('; ', array_filter($notes));
    }

    /**
     * The shift the person usually had in the period, for the header —
     * "8:00 AM–12:00 PM, 1:00 PM–5:00 PM". Rest days aside.
     *
     * @param  list<array<string, mixed>>  $cells
     */
    private function usualShift(array $cells): ?string
    {
        $label = collect($cells)
            ->pluck('shift')
            ->filter(fn (?string $label): bool => filled($label) && $label !== 'Rest day')
            ->countBy()
            ->sortDesc()
            ->keys()
            ->first();

        if ($label === null) {
            return null;
        }

        return str_replace(' · ', ', ', (string) preg_replace_callback(
            '/\b(\d{2}):(\d{2})\b/',
            fn (array $m): string => self::twelveHour(((int) $m[1]) * 60 + (int) $m[2]),
            (string) $label,
        ));
    }

    /**
     * The period's sums. Overtime is counted whole and as approved, since only
     * approved overtime is paid (ADR 0118).
     *
     * @param  list<array<string, mixed>>  $days
     * @return array<string, int>
     */
    private function totals(array $days): array
    {
        $past = collect($days)->reject(fn (array $day): bool => $day['is_future']);
        $count = fn (string ...$statuses): int => $past->whereIn('status', $statuses)->count();

        return [
            'days_present' => $count(...AttendanceRecord::PRESENT_STATUSES),
            'absences' => $count('absent'),
            'leave_days' => $count('on_leave'),
            'rest_days' => $count('day_off'),
            'holidays' => $count('holiday'),
            'incomplete_days' => $past->where('status', 'incomplete')->where('is_open', false)->count(),
            'late_days' => $past->where('late_minutes', '>', 0)->count(),
            'worked_minutes' => (int) $past->sum('worked_minutes'),
            'late_minutes' => (int) $past->sum('late_minutes'),
            'undertime_minutes' => (int) $past->sum('undertime_minutes'),
            'overtime_minutes' => (int) $past->sum('overtime_minutes'),
            'approved_overtime_minutes' => (int) $past->sum('approved_overtime_minutes'),
        ];
    }

    /**
     * The window's saved days with their punches, keyed "employee_id|Y-m-d".
     *
     * @param  list<int>  $ids
     * @return Collection<string, AttendanceRecord>
     */
    private function recordsWithPunches(array $ids, string $from, string $to): Collection
    {
        return AttendanceRecord::query()
            ->with('punches:id,attendance_record_id,type,punched_at')
            ->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$from, $to])
            ->get(['id', 'employee_id', 'work_date', 'rules', 'first_in_at', 'last_out_at', 'is_manual'])
            ->keyBy(fn (AttendanceRecord $r): string => $r->employee_id.'|'.$r->work_date->format('Y-m-d'));
    }

    // ── The day's times (pure, and tested on their own) ────────────────────

    /**
     * The stretches on the clock, from the day's punches in order: a clock-in
     * or a break's end starts one, a break or a clock-out ends it. One still
     * open at the end has no end. A punch out of turn (a second clock-in) is
     * passed over, as the day's own totals pass over it.
     *
     * A day with no punches but times on it (an old record) is one stretch,
     * from its first clock-in to its last clock-out.
     *
     * @param  list<array{type: string, minute: int}>  $punches
     * @return list<array{0: int, 1: ?int}>
     */
    public static function sessions(array $punches, ?int $firstIn = null, ?int $lastOut = null): array
    {
        if ($punches === []) {
            return $firstIn === null ? [] : [[$firstIn, $lastOut]];
        }

        $sessions = [];
        $open = null;

        foreach ($punches as $punch) {
            if (in_array($punch['type'], ['clock_in', 'break_end'], true) && $open === null) {
                $open = $punch['minute'];
            } elseif (in_array($punch['type'], ['break_start', 'clock_out'], true) && $open !== null) {
                $sessions[] = [$open, max($open, $punch['minute'])];
                $open = null;
            }
        }

        if ($open !== null) {
            $sessions[] = [$open, null];
        }

        return $sessions;
    }

    /**
     * Where the morning ends and the afternoon starts, in minutes from the
     * work date's midnight: the middle of the shift's lunch gap, the middle
     * of a one-piece shift, or noon.
     *
     * @param  list<array{0: int, 1: int}>  $shift  From {@see shiftSegments()}.
     */
    public static function splitPoint(array $shift): int
    {
        return match (true) {
            count($shift) >= 2 => intdiv($shift[0][1] + $shift[1][0], 2),
            count($shift) === 1 => intdiv($shift[0][0] + $shift[0][1], 2),
            default => self::NOON,
        };
    }

    /**
     * The stretches placed in the DTR's four columns.
     *
     *  - All before the split: the morning, from the first arrival to the last
     *    departure. All after it: the afternoon, the same way.
     *  - Across it in one stretch: arrived in the morning, left in the
     *    afternoon, no lunch punched.
     *  - Across it with breaks: the break nearest the split is lunch — the
     *    morning's departure and the afternoon's arrival.
     *
     * Every other break is returned to be named in the remarks.
     *
     * @param  list<array{0: int, 1: ?int}>  $sessions
     * @return array{am_in: ?int, am_out: ?int, pm_in: ?int, pm_out: ?int, breaks: list<array{0: int, 1: int}>}
     */
    public static function split(array $sessions, int $at): array
    {
        $none = ['am_in' => null, 'am_out' => null, 'pm_in' => null, 'pm_out' => null, 'breaks' => []];
        $n = count($sessions);

        if ($n === 0) {
            return $none;
        }

        $gaps = [];
        for ($i = 0; $i < $n - 1; $i++) {
            $gaps[$i] = [(int) $sessions[$i][1], $sessions[$i + 1][0]];
        }

        $first = $sessions[0][0];
        $last = $sessions[$n - 1][1];

        $morning = collect($sessions)->every(fn (array $s): bool => $s[1] !== null && $s[1] <= $at);
        $afternoon = collect($sessions)->every(fn (array $s): bool => $s[0] >= $at);

        if ($morning) {
            return [...$none, 'am_in' => $first, 'am_out' => $last, 'breaks' => array_values($gaps)];
        }

        if ($afternoon) {
            return [...$none, 'pm_in' => $first, 'pm_out' => $last, 'breaks' => array_values($gaps)];
        }

        if ($n === 1) {
            return [...$none, 'am_in' => $first, 'pm_out' => $last];
        }

        // Lunch is the break nearest the split (the first, on a tie).
        $lunch = 0;
        $nearest = PHP_INT_MAX;

        foreach ($gaps as $i => [$from, $to]) {
            $distance = $at >= $from && $at <= $to ? 0 : min(abs($at - $from), abs($at - $to));

            if ($distance < $nearest) {
                [$lunch, $nearest] = [$i, $distance];
            }
        }

        return [
            'am_in' => $first,
            'am_out' => $gaps[$lunch][0],
            'pm_in' => $gaps[$lunch][1],
            'pm_out' => $last,
            'breaks' => array_values(array_filter($gaps, fn (int $i): bool => $i !== $lunch, ARRAY_FILTER_USE_KEY)),
        ];
    }

    /**
     * A shift's clock-face segments ("08:00"–"12:00") as minutes from the work
     * date's midnight, each later than the one before: a segment that ends
     * past midnight, or starts after one that did, runs on into the next day.
     *
     * @param  list<array{start?: string, end?: string}>|mixed  $segments
     * @return list<array{0: int, 1: int}>
     */
    public static function shiftSegments(mixed $segments): array
    {
        $out = [];
        $floor = 0;

        foreach (is_array($segments) ? $segments : [] as $segment) {
            $start = self::minutesOfClock($segment['start'] ?? null);
            $end = self::minutesOfClock($segment['end'] ?? null);

            if ($start === null || $end === null) {
                continue;
            }

            while ($start < $floor) {
                $start += 1440;
            }

            while ($end <= $start) {
                $end += 1440;
            }

            $out[] = [$start, $end];
            $floor = $end;
        }

        return $out;
    }

    /**
     * A minute of the day as the DTR shows it: the clock time, and how many
     * days off the work date it falls (a night shift's clock-out is +1).
     *
     * @return array{at: string, day_offset: int, minute: int}
     */
    public static function clock(int $minute): array
    {
        return [
            'at' => self::clockFace($minute),
            'day_offset' => intdiv($minute - (($minute % 1440 + 1440) % 1440), 1440),
            'minute' => $minute,
        ];
    }

    /**
     * "08:05" for a minute of the day, whichever day it falls on.
     */
    public static function clockFace(int $minute): string
    {
        $m = ($minute % 1440 + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    }

    /**
     * "8:05 AM" for a minute of the day.
     */
    public static function twelveHour(int $minute): string
    {
        $m = ($minute % 1440 + 1440) % 1440;
        $hour = intdiv($m, 60);

        return sprintf('%d:%02d %s', $hour % 12 === 0 ? 12 : $hour % 12, $m % 60, $hour < 12 ? 'AM' : 'PM');
    }

    /**
     * "8:05" for minutes worked, late or over: hours and minutes.
     */
    public static function duration(int $minutes): string
    {
        return $minutes <= 0 ? '' : sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private static function minuteOf(CarbonInterface $instant, CarbonImmutable $midnight): int
    {
        return (int) floor(($instant->getTimestamp() - $midnight->getTimestamp()) / 60);
    }

    private static function minutesOfClock(mixed $value): ?int
    {
        if (! is_string($value) || preg_match('/^(\d{1,2}):(\d{2})/', $value, $m) !== 1) {
            return null;
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    }
}
