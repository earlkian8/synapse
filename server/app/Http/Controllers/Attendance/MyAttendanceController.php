<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\PunchRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\WorkLocation;
use App\Support\ActivityLogger;
use App\Support\Attendance\AttendanceClock;
use App\Support\Attendance\AttendancePunchException;
use App\Support\Attendance\OfficeNetworks;
use App\Support\Attendance\PunchPhotos;
use App\Support\OrganizationClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Employee self-service: the personal Clock In/Out surface and DTR history.
 * Backed by the same {@see AttendanceClock} the mobile API uses, so a web punch and a
 * phone punch are indistinguishable downstream (only the `source` differs).
 */
class MyAttendanceController extends Controller
{
    public function __construct(private readonly AttendanceClock $clock) {}

    /**
     * My clock card, today's punches and recent DTR history.
     */
    public function index(Request $request): Response
    {
        $employee = $this->employee($request);

        // The shift they are on (a night shift after midnight included), or the
        // day their next clock-in would open.
        $record = $this->clock->currentRecord($employee);

        $history = AttendanceRecord::query()
            ->with('punches')
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', CarbonImmutable::parse(OrganizationClock::today(WorkLocation::timezoneFor($employee)))->subDays(30)->toDateString())
            ->orderByDesc('work_date')
            ->get();

        $shift = $this->clock->shiftFor($employee, $record->work_date->toDateString());

        return Inertia::render('attendance/me', [
            'employee' => [
                'full_name' => $employee->full_name,
                'initials' => $employee->initials(),
                'photo' => $employee->photo_url,
                'employee_no' => $employee->employee_no,
                // The shift for the day on the card — the one the resolver says
                // applies, which a roster override can change for today alone.
                'schedule' => [
                    'name' => $shift->scheduleName ?? 'Default hours',
                    'start_time' => $shift->startTime(),
                    'end_time' => $shift->endTime(),
                    'hours' => $shift->label(),
                    'source' => $shift->source,
                    'is_working_day' => $shift->isWorkingDay,
                ],
            ],
            'today' => (new AttendanceRecordResource($record))->resolve($request),
            'nextExpected' => $this->clock->nextExpected($record),
            'allowed' => $this->clock->allowed($record),
            'history' => AttendanceRecordResource::collection($history)->resolve($request),
            'summary' => $this->monthSummary($employee->id),
            // Whether today's policy wants a web punch on the office network,
            // and whether this browser is on it now (ADR 0119); null when not.
            'network' => app(OfficeNetworks::class)->status($employee, $request->ip(), $this->clock->policyOf($record), 'web'),
            'can' => [
                'clock' => $request->user()->can('attendance.clock'),
            ],
        ]);
    }

    /**
     * Record one of my own punches (web self-service, source = web).
     */
    public function punch(PunchRequest $request): RedirectResponse
    {
        $employee = $this->employee($request);

        $photo = PunchPhotos::store($request->file('photo'));

        try {
            $record = $this->clock->punch($employee, $request->string('type')->toString(), [
                'source' => 'web',
                'latitude' => $request->input('latitude'),
                'longitude' => $request->input('longitude'),
                'accuracy' => $request->input('accuracy'),
                'photo' => $photo,
                'note' => $request->input('note'),
                // Checked against the sites' office networks (ADR 0119).
                'ip' => $request->ip(),
            ]);
        } catch (AttendancePunchException $e) {
            PunchPhotos::forget($photo);

            return $this->respond($e->getMessage(), 'warning');
        }

        ActivityLogger::log(
            event: 'updated',
            description: $this->punchLabel($request->string('type')->toString()).' (self-service)',
            subject: $record,
            logName: 'attendance',
            subjectLabel: $employee->full_name,
        );

        return $this->respond($this->punchLabel($request->string('type')->toString()).'.');
    }

    /**
     * Resolve the signed-in user's Employee record, or 403 if unlinked.
     */
    private function employee(Request $request): Employee
    {
        $employee = $request->user()->employee()->first();

        if (! $employee) {
            throw new HttpException(403, 'Your account is not linked to an employee record.');
        }

        return $employee;
    }

    /**
     * This month's headline figures for the employee.
     *
     * @return array<string, int|float>
     */
    private function monthSummary(int $employeeId): array
    {
        $now = OrganizationClock::now(WorkLocation::timezoneFor($employeeId));

        $records = AttendanceRecord::query()
            ->where('employee_id', $employeeId)
            ->whereYear('work_date', $now->year)
            ->whereMonth('work_date', $now->month)
            ->get(['status', 'worked_minutes', 'late_minutes', 'overtime_minutes']);

        return [
            'worked_hours' => round($records->sum('worked_minutes') / 60, 1),
            'overtime_hours' => round($records->sum('overtime_minutes') / 60, 1),
            'late_count' => $records->where('late_minutes', '>', 0)->count(),
            'absent_count' => $records->where('status', 'absent')->count(),
        ];
    }

    private function punchLabel(string $type): string
    {
        return match ($type) {
            'clock_in' => 'Clocked in',
            'clock_out' => 'Clocked out',
            'break_start' => 'Started break',
            'break_end' => 'Ended break',
            default => 'Punched',
        };
    }

    private function respond(string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }
}
