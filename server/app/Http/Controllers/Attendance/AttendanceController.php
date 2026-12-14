<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ReapplyScheduleRequest;
use App\Http\Requests\Attendance\StoreAttendanceRecordRequest;
use App\Http\Requests\Attendance\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Queries\AttendanceMonthlyReport;
use App\Queries\AttendanceRecordsIndexQuery;
use App\Queries\AttendanceStatistics;
use App\Queries\AttendanceWeeklyQuery;
use App\Support\ActivityLogger;
use App\Support\Attendance\AttendanceClock;
use App\Support\Attendance\AttendanceException;
use App\Support\Attendance\AttendanceReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The HR-facing attendance board — a day's Daily Time Records for the whole team,
 * with manual entry, corrections and sign-off. Self-service clocking lives in
 * {@see MyAttendanceController}; the mobile API in App\Http\Controllers\Api.
 * The shift roster — the plan the record is judged against — is the module's
 * other section ({@see ShiftRosterController}, ADR 0090).
 */
class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceClock $clock) {}

    /**
     * The attendance workspace: a daily log, a weekly grid and a monthly report.
     * Only the active tab's dataset is built — the other closures stay cheap on
     * the (default) daily tab and are fetched on demand via Inertia partial
     * reloads when the tab changes.
     */
    public function index(
        Request $request,
        AttendanceRecordsIndexQuery $query,
        AttendanceStatistics $statistics,
        AttendanceWeeklyQuery $weekly,
        AttendanceMonthlyReport $monthly,
    ): Response|RedirectResponse {
        // One sidebar entry for the module (ADR 0090): somebody who may see the
        // roster but not the time records lands on the roster, and somebody who
        // only looks after the kiosks (ADR 0092) or the QR stations (ADR 0103)
        // on those.
        if ($request->user()->cannot('attendance.view')) {
            // Somebody who only clocks themselves in lands on their own record.
            if ($request->user()->can('attendance.clock')
                && ! $request->user()->canAny(['attendance.roster.view', 'attendance.kiosks.manage', 'attendance.qr.manage', 'attendance.qr.display'])) {
                return redirect()->route('attendance.me');
            }

            if ($request->user()->can('attendance.roster.view')) {
                return redirect()->route('attendance.roster.index');
            }

            if ($request->user()->can('attendance.kiosks.manage')) {
                return redirect()->route('attendance.kiosks.index');
            }

            abort_unless($request->user()->canAny(['attendance.qr.manage', 'attendance.qr.display']), 403);

            return redirect()->route('attendance.qr.index');
        }

        $date = $query->date($request);
        $tab = $this->tab($request);
        $department = $request->integer('department') ?: null;
        $search = $request->string('search')->toString();

        return Inertia::render('attendance/index', [
            'records' => fn () => $tab === 'today'
                ? AttendanceRecordResource::collection($query->get($request))->resolve($request)
                : [],
            'week' => fn () => $tab === 'weekly'
                ? $weekly->toArray($date, $department, $search)
                : null,
            'report' => fn () => $tab === 'monthly'
                ? $monthly->toArray($date, $department, $search)
                : null,
            'stats' => $statistics->toArray($date),
            'options' => $this->indexOptions(),
            'can' => $this->permissions($request),
            'filters' => [
                'date' => $date,
                'tab' => $tab,
                'search' => $search,
                'status' => $query->status($request),
                'department' => $department,
            ],
        ]);
    }

    /**
     * The active workspace tab; defaults to the daily log.
     */
    private function tab(Request $request): string
    {
        $tab = $request->string('tab')->toString();

        return in_array($tab, ['today', 'weekly', 'monthly'], true) ? $tab : 'today';
    }

    /**
     * One record with its full punch timeline — the day-detail drawer fetch.
     */
    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        $attendanceRecord->load([
            'employee:id,first_name,middle_name,last_name,suffix,employee_no,photo,department_id,position_id',
            'employee.department:id,name',
            'employee.position:id,title',
            'punches.recorder:id,first_name,middle_name,last_name,suffix',
            // Where each punch was (ADR 0040), the office network it came
            // through (ADR 0119), and the kiosk it was made at (ADR 0092).
            'punches.location:id,name,radius_meters,fence_type',
            'punches.networkLocation:id,name,deleted_at',
            'punches.kiosk:id,name,deleted_at',
            'punches.qrStation:id,name,deleted_at',
            'replacedPunches',
            'approver:id,first_name,middle_name,last_name,suffix',
        ]);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * HR manual entry of a record for an employee/date (times recomputed server-side).
     */
    public function store(StoreAttendanceRecordRequest $request): RedirectResponse
    {
        $employee = Employee::findOrFail($request->integer('employee_id'));

        try {
            // One transaction: a policy that refuses entry by HR must not leave
            // the day it opened behind.
            $record = DB::transaction(function () use ($request, $employee): AttendanceRecord {
                $record = $this->clock->openRecord($employee, $request->date('work_date')->toDateString());
                $this->clock->applyManualPunches($record, $request->only(['time_in', 'break_start', 'break_end', 'time_out']), $request->user()->id);

                return $record;
            });
        } catch (AttendanceException $e) {
            return $this->respond($e->getMessage(), 'warning');
        }

        if ($request->filled('remarks')) {
            $record->update(['remarks' => $request->string('remarks')->toString()]);
        }

        ActivityLogger::log(
            event: 'created',
            description: "Recorded attendance for {$employee->full_name} on {$record->work_date->format('M j')}",
            subject: $record,
            logName: 'attendance',
            subjectLabel: $employee->full_name,
        );

        return $this->respond('Attendance recorded.');
    }

    /**
     * Correct an existing record's punch times and/or remarks.
     */
    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $attendanceRecord): RedirectResponse
    {
        try {
            $this->clock->applyManualPunches($attendanceRecord, $request->only(['time_in', 'break_start', 'break_end', 'time_out']), $request->user()->id);
        } catch (AttendanceException $e) {
            return $this->respond($e->getMessage(), 'warning');
        }

        $attendanceRecord->update(['remarks' => $request->string('remarks')->toString() ?: null]);
        $attendanceRecord->load('employee:id,first_name,middle_name,last_name,suffix');

        ActivityLogger::log(
            event: 'updated',
            description: "Corrected attendance for {$attendanceRecord->employee?->full_name} on {$attendanceRecord->work_date->format('M j')}",
            subject: $attendanceRecord,
            logName: 'attendance',
            subjectLabel: $attendanceRecord->employee?->full_name ?? 'employee',
        );

        return $this->respond('Attendance updated.');
    }

    /**
     * Sign a day off: what was awaiting review on it — overtime that
     * needs approval — is approved as it stands.
     */
    public function approve(Request $request, AttendanceRecord $attendanceRecord, AttendanceReview $review): RedirectResponse
    {
        try {
            $review->signOff($attendanceRecord, $request->user());
        } catch (AttendanceException $e) {
            return $this->respond($e->getMessage(), 'warning');
        }

        return $this->respond('Day signed off.');
    }

    /**
     * Re-judge one day by the employee's current schedule, attendance policy and
     * the holiday calendar. A day keeps the rules it opened with (ADR 0036, 0038);
     * this is the explicit way they change, so it is always logged — with the rules
     * that now apply.
     */
    public function reapply(AttendanceRecord $attendanceRecord): RedirectResponse
    {
        try {
            $changed = $this->clock->reapplySchedule($attendanceRecord);
        } catch (AttendanceException $e) {
            return $this->respond($e->getMessage(), 'warning');
        }

        $name = $attendanceRecord->employee?->full_name ?? 'employee';

        ActivityLogger::log(
            event: 'updated',
            description: "Re-applied the current schedule and policy to {$name}'s attendance on {$attendanceRecord->work_date->format('M j')}",
            subject: $attendanceRecord,
            properties: ['changed' => $changed, 'rules' => $attendanceRecord->rules],
            logName: 'attendance',
            subjectLabel: $name,
        );

        return $this->respond(
            $changed ? 'Day re-judged by the current schedule and policy.' : 'This day already matches the current schedule and policy.',
            $changed ? 'success' : 'info',
        );
    }

    /**
     * Re-apply current schedules and policies to every recorded day in a period
     * (optionally one department's) — after a schedule or policy was corrected, or
     * a holiday added late. Walked in date order, because weekly overtime and a
     * monthly grace allowance read the days before each one.
     */
    public function reapplyRange(ReapplyScheduleRequest $request, AttendanceReview $review): RedirectResponse
    {
        ['total' => $total, 'changed' => $changed] = $review->reapplyRange(
            $request->date('from')->toDateString(),
            $request->date('to')->toDateString(),
            $request->integer('department') ?: null,
        );

        return $this->respond(
            $total > 0
                ? "Re-applied to {$total} ".str('day')->plural($total)." — {$changed} changed."
                : 'No recorded days in that period.',
            $total > 0 ? 'success' : 'info',
        );
    }

    /**
     * Sign off every day still awaiting it — a one-click way to clear the queue
     * instead of one day at a time. Only pending days are touched; each goes
     * through the engine, so the signer's own day is left and counted.
     */
    public function approveAll(Request $request, AttendanceReview $review): RedirectResponse
    {
        ['signed' => $count, 'skipped' => $skipped] = $review->signOffPending($request->user());

        $left = $skipped > 0 ? " {$skipped} left — your own." : '';

        return $this->respond(
            $count > 0
                ? "Approved {$count} pending record".($count === 1 ? '' : 's').".{$left}"
                : ($skipped > 0 ? "Nothing approved.{$left}" : 'No pending records to approve.'),
            $count > 0 ? 'success' : 'info',
        );
    }

    /**
     * Delete a record (and its punches via cascade).
     */
    public function destroy(AttendanceRecord $attendanceRecord): RedirectResponse
    {
        $attendanceRecord->load('employee:id,first_name,middle_name,last_name,suffix');
        $name = $attendanceRecord->employee?->full_name ?? 'employee';
        $date = $attendanceRecord->work_date->format('M j');

        try {
            $this->clock->deleteRecord($attendanceRecord);
        } catch (AttendanceException $e) {
            return $this->respond($e->getMessage(), 'warning');
        }

        ActivityLogger::log(
            event: 'deleted',
            description: "Deleted attendance for {$name} on {$date}",
            logName: 'attendance',
            subjectLabel: $name,
        );

        return $this->respond('Attendance record deleted.');
    }

    /**
     * @return array<string, bool>
     */
    private function permissions(Request $request): array
    {
        $user = $request->user();

        return [
            'manage' => $user->can('attendance.manage'),
            'clock' => $user->can('attendance.clock'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function indexOptions(): array
    {
        return [
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'employees' => Employee::query()
                ->orderBy('first_name')
                ->limit(500)
                ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'employee_no'])
                ->map(fn (Employee $e): array => [
                    'id' => $e->id,
                    'full_name' => $e->full_name,
                    'employee_no' => $e->employee_no,
                ]),
        ];
    }

    private function respond(string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }
}
