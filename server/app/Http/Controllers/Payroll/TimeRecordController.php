<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\TimeRecordsRequest;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Queries\PayrollScreens;
use App\Support\Payroll\PayrollDocuments;
use App\Support\Payroll\PayrollSpreadsheets;
use App\Support\Payroll\TimeRecords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Daily time records (ADR 0122): everybody's days for a period on screen, and
 * as a PDF to sign or an Excel workbook — for everybody in view, for one
 * person, or for the people and dates of a pay run. Reading them takes
 * `payroll.view`. Every file is built by {@see TimeRecords}.
 */
class TimeRecordController extends Controller
{
    public function __construct(
        private readonly TimeRecords $timeRecords,
        private readonly PayrollDocuments $documents,
        private readonly PayrollSpreadsheets $sheets,
    ) {}

    public function index(Request $request, PayrollScreens $screens): Response
    {
        return Inertia::render('payroll/time-records', $screens->timeRecords($request));
    }

    /**
     * Everybody in view: the department and search the screen is filtered by.
     */
    public function export(TimeRecordsRequest $request, string $format): StreamedResponse|HttpResponse|RedirectResponse
    {
        ['from' => $from, 'to' => $to] = $request->validated();
        $people = $this->timeRecords->people($from, $to, $request->integer('department') ?: null, $request->string('search')->toString());

        if ((clone $people)->count() > TimeRecords::MAX_PEOPLE_PER_FILE) {
            return $this->tooMany('Choose a department, or download them a department at a time.');
        }

        return $this->send($people->get(), $from, $to, $format, PayrollDocuments::timeRecordsFilename($from, $to, $format));
    }

    /**
     * One person's.
     */
    public function employee(TimeRecordsRequest $request, Employee $employee, string $format): StreamedResponse|HttpResponse
    {
        ['from' => $from, 'to' => $to] = $request->validated();

        return $this->send(collect([$employee]), $from, $to, $format, PayrollDocuments::timeRecordsFilename($from, $to, $format, $employee->employee_no ?: $employee->full_name));
    }

    /**
     * The people a run pays, over its dates. A 13th-month run covers the year
     * and is worked out from pay, not days, so it has none.
     */
    public function run(PayrollRun $payrollRun, string $format): StreamedResponse|HttpResponse|RedirectResponse
    {
        abort_if($payrollRun->kind === 'thirteenth_month' || $payrollRun->payslips()->doesntExist(), 404);

        $people = Employee::withTrashed()
            ->whereIn('id', $payrollRun->payslips()->select('employee_id'))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id');

        if ((clone $people)->count() > TimeRecords::MAX_PEOPLE_PER_FILE) {
            return $this->tooMany('Download them from Payroll → DTR, a department at a time.');
        }

        $people = $people->get();

        return $this->send($people, $payrollRun->period_start->toDateString(), $payrollRun->period_end->toDateString(), $format, PayrollDocuments::filename($payrollRun, 'dtr', $format));
    }

    private function tooMany(string $instead): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'warning', 'message' => 'One file holds the time records of '.TimeRecords::MAX_PEOPLE_PER_FILE.' people at most. '.$instead]);

        return back();
    }

    /**
     * @param  Collection<int, Employee>  $people
     */
    private function send(Collection $people, string $from, string $to, string $format, string $filename): StreamedResponse|HttpResponse
    {
        $cards = $this->timeRecords->for($people, $from, $to);

        if ($format === 'xlsx') {
            return $this->sheets->timeRecordsXlsx($cards, $from, $to, $filename);
        }

        return response($this->documents->timeRecords($cards, $from, $to), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
