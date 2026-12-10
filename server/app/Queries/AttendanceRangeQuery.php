<?php

namespace App\Queries;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Support\Attendance\AttendanceCalculator;
use App\Support\Attendance\DayRules;
use App\Support\Attendance\ResolvedShift;
use App\Support\Attendance\ShiftResolver;
use App\Support\HolidayCalendar;
use App\Support\OrganizationClock;
use App\Support\Payroll\PayrollEngine;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Builds a per-employee, per-day matrix of attendance across a date range — the
 * shared foundation for the weekly grid ({@see AttendanceWeeklyQuery}), the
 * monthly report ({@see AttendanceMonthlyReport}) and Payroll's pay
 * ({@see PayrollEngine}, ADR 0118), so pay and the screens
 * read a day the same way.
 *
 * Like the daily roster, every (filtered) employee appears for every day: a saved
 * {@see AttendanceRecord}'s status + totals where one exists, otherwise a
 * synthesized cell (on_leave / holiday / day_off / absent). Days after the
 * organisation's today carry a null status (nothing has happened yet) so the UI
 * can leave them blank.
 */
class AttendanceRangeQuery
{
    public function __construct(private readonly ShiftResolver $shifts = new ShiftResolver) {}

    /**
     * Eligible employees paired with their ordered day-cells for [start, end].
     *
     * @return Collection<int, array{employee: Employee, cells: list<array<string, mixed>>}>
     */
    public function days(string $start, string $end, ?int $department = null, string $search = ''): Collection
    {
        $employees = Employee::query()
            ->with(['department:id,name'])
            ->when($department, fn (Builder $q) => $q->where('department_id', $department))
            ->when($search !== '', fn (Builder $q) => $q->search($search))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        return $this->forEmployees($employees, $start, $end);
    }

    /**
     * The same matrix for a set of employees the caller already chose — how
     * Payroll reads the days it pays (ADR 0118), in the order given.
     *
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, array{employee: Employee, cells: list<array<string, mixed>>}>
     */
    public function forEmployees(Collection $employees, string $start, string $end): Collection
    {
        $startDate = CarbonImmutable::parse($start)->startOfDay();
        $endDate = CarbonImmutable::parse($end)->startOfDay();
        $today = CarbonImmutable::parse(OrganizationClock::today());
        $ids = $employees->pluck('id')->all();

        if ($ids === []) {
            return collect();
        }

        // All saved records in the window, grouped by employee then keyed by date.
        $records = AttendanceRecord::query()
            ->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->get()
            ->groupBy('employee_id')
            ->map(fn (Collection $rows): Collection => $rows->keyBy(
                fn (AttendanceRecord $record): string => $record->work_date->format('Y-m-d'),
            ));

        // Approved leave overlapping the window, grouped by employee.
        // Whether each is paid comes with it, for Payroll (ADR 0118).
        $leaves = LeaveRequest::query()
            ->with('type:id,is_paid')
            ->whereIn('employee_id', $ids)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $endDate->toDateString())
            ->whereDate('end_date', '>=', $startDate->toDateString())
            ->get(['employee_id', 'leave_type_id', 'start_date', 'end_date', 'is_half_day'])
            ->groupBy('employee_id');

        // The window's holidays, loaded once — each person's, their site's
        // local ones included (ADR 0078).
        $holidays = HolidayCalendar::forEmployees($employees, $startDate, $endDate);

        // Every shift in the window, resolved in a fixed number of queries
        // however wide the range is (ADR 0037).
        $shifts = $this->shifts->forMany($employees, $startDate->toDateString(), $endDate->toDateString());

        return $employees
            ->map(function (Employee $employee) use ($records, $leaves, $holidays, $shifts, $startDate, $endDate, $today): array {
                $own = $records->get($employee->id) ?? collect();
                $ownLeaves = $leaves->get($employee->id) ?? collect();
                $ownShifts = $shifts[$employee->id] ?? [];

                $cells = [];

                for ($day = $startDate; $day->lte($endDate); $day = $day->addDay()) {
                    $date = $day->format('Y-m-d');

                    $cells[] = $this->cell(
                        $day,
                        $today,
                        $ownShifts[$date] ?? ResolvedShift::fallback($date),
                        $own,
                        $ownLeaves,
                        $holidays->on($date, $employee->id),
                    );
                }

                return ['employee' => $employee, 'cells' => $cells];
            })
            ->values();
    }

    /**
     * One day's cell for an employee: the saved record's figures, or a synthesized
     * status when there is none (and a null status for days still in the future).
     *
     * @param  Collection<string, AttendanceRecord>  $records  keyed by Y-m-d
     * @param  Collection<int, LeaveRequest>  $leaves
     * @return array<string, mixed>
     */
    private function cell(
        CarbonImmutable $day,
        CarbonImmutable $today,
        ResolvedShift $shift,
        Collection $records,
        Collection $leaves,
        ?Holiday $holiday,
    ): array {
        $date = $day->format('Y-m-d');
        $isFuture = $day->gt($today);

        $record = $records->get($date);
        $leave = $this->leaveOn($leaves, $day);

        if ($record) {
            return [
                'date' => $date,
                'status' => $record->status,
                // What Payroll prices the day by (ADR 0118): the holiday and the
                // working day it was judged with, and the leave behind it.
                'holiday_type' => $record->rules['holiday_type'] ?? $holiday?->type,
                'is_working_day' => (bool) ($record->rules['is_working_day'] ?? $shift->isWorkingDay),
                'leave' => $leave,
                'worked_minutes' => (int) $record->worked_minutes,
                'late_minutes' => (int) $record->late_minutes,
                'overtime_minutes' => (int) $record->overtime_minutes,
                'undertime_minutes' => (int) $record->undertime_minutes,
                'regular_minutes' => (int) $record->regular_minutes,
                'approved_overtime_minutes' => (int) $record->approved_overtime_minutes,
                'night_minutes' => (int) $record->night_minutes,
                'rest_day_minutes' => (int) $record->rest_day_minutes,
                'holiday_minutes' => (int) $record->holiday_minutes,
                'flags' => array_values($record->flags ?? []),
                'first_in_at' => $record->first_in_at?->toIso8601String(),
                // The clock the day was judged on, when it is a site's own (ADR 0079).
                'timezone' => filled($record->rules['timezone'] ?? null) ? $record->rules['timezone'] : null,
                'last_out_at' => $record->last_out_at?->toIso8601String(),
                // The holiday the day was judged with, which is not necessarily
                // the calendar's today (ADR 0036).
                'holiday' => $record->rules['holiday_name'] ?? null,
                'hashid' => $record->hashid,
                'is_future' => false,
                'shift' => $shift->label(),
                'shift_source' => $shift->source,
            ];
        }

        $rules = DayRules::fromShift($shift, $holiday);
        $status = $isFuture
            ? null
            : AttendanceCalculator::noPunchStatus($rules, $leave !== null);

        return [
            'date' => $date,
            'status' => $status,
            'holiday_type' => $holiday?->type,
            'is_working_day' => $rules->isWorkingDay,
            'leave' => $leave,
            'worked_minutes' => 0,
            'late_minutes' => 0,
            'overtime_minutes' => 0,
            'undertime_minutes' => 0,
            'regular_minutes' => 0,
            'approved_overtime_minutes' => 0,
            'night_minutes' => 0,
            'rest_day_minutes' => 0,
            'holiday_minutes' => 0,
            'flags' => [],
            'first_in_at' => null,
            'last_out_at' => null,
            'holiday' => $holiday?->name,
            'hashid' => null,
            'is_future' => $isFuture,
            'shift' => $shift->label(),
            'shift_source' => $shift->source,
        ];
    }

    /**
     * The employee's approved leave covering the given day, if any: whether its
     * type is paid, and whether it is a half day.
     *
     * @param  Collection<int, LeaveRequest>  $leaves
     * @return array{paid: bool, half_day: bool}|null
     */
    private function leaveOn(Collection $leaves, CarbonInterface $day): ?array
    {
        $leave = $leaves->first(
            fn (LeaveRequest $leave): bool => $day->betweenIncluded($leave->start_date, $leave->end_date),
        );

        return $leave === null ? null : [
            'paid' => (bool) ($leave->type?->is_paid ?? true),
            'half_day' => (bool) $leave->is_half_day,
        ];
    }
}
