<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\AddPayrollPeopleRequest;
use App\Http\Requests\Payroll\GeneratePayrollRequest;
use App\Http\Requests\Payroll\VoidPayrollRunRequest;
use App\Models\PayrollRun;
use App\Queries\PayrollScreens;
use App\Support\Payroll\PayrollDocuments;
use App\Support\Payroll\PayrollException;
use App\Support\Payroll\PayrollSpreadsheets;
use App\Support\Payroll\PayrollWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll runs (ADR 0118): the list, one run whole, generating one in a click,
 * and carrying it from draft through approval to release — or voiding it. Seeing
 * needs `payroll.view`; generating and changing a draft `payroll.manage`;
 * approving, releasing and voiding `payroll.approve`. Runs are addressed by
 * hashid. Every step goes through {@see PayrollWorkflow}.
 */
class PayrollRunController extends Controller
{
    public function __construct(
        private readonly PayrollWorkflow $workflow,
        private readonly PayrollScreens $screens,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('payroll/runs', $this->screens->runs($request));
    }

    public function show(Request $request, PayrollRun $payrollRun): Response
    {
        return Inertia::render('payroll/run', $this->screens->run($payrollRun, $request));
    }

    public function store(GeneratePayrollRequest $request): RedirectResponse
    {
        try {
            $result = $this->workflow->generate($request->validated(), $request->user());
        } catch (PayrollException $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);

            return back();
        }

        $run = $result['run'];
        $left = array_filter([
            $result['no_salary'] > 0 ? "{$result['no_salary']} without a salary on their record" : null,
            $result['already_paid'] !== [] ? count($result['already_paid']).' already paid for these dates' : null,
            $result['nothing_due'] > 0 ? "{$result['nothing_due']} with nothing due" : null,
        ]);

        Inertia::flash('toast', [
            'type' => $left === [] ? 'success' : 'info',
            'message' => "{$run->reference} generated for {$run->employee_count} ".str('person')->plural($run->employee_count).'.'.($left !== [] ? ' Left out: '.implode('; ', $left).'.' : ''),
        ]);

        return to_route('payroll.runs.show', $run);
    }

    public function recompute(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->recompute($payrollRun, $request->user()), 'Recomputed from attendance and the settings as they stand.');
    }

    public function addPeople(AddPayrollPeopleRequest $request, PayrollRun $payrollRun): RedirectResponse
    {
        try {
            $result = $this->workflow->addPeople($payrollRun, $request->validated('employee_ids'), $request->user());
        } catch (PayrollException $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => $result['already_paid'] === [] ? 'success' : 'info',
            'message' => "Added {$result['added']} ".str('person')->plural($result['added']).'.'.($result['already_paid'] !== [] ? ' Already paid for these dates: '.implode(', ', $result['already_paid']).'.' : ''),
        ]);

        return back();
    }

    public function destroy(PayrollRun $payrollRun): RedirectResponse
    {
        try {
            $this->workflow->delete($payrollRun);
        } catch (PayrollException $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft deleted.']);

        return to_route('payroll.runs.index');
    }

    public function approve(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->approve($payrollRun, $request->user()), 'Approved. The figures are locked; release the run to show the payslips.');
    }

    public function reopen(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->reopen($payrollRun, $request->user()), 'Back to a draft. Approve it again when it is right.');
    }

    public function release(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->release($payrollRun, $request->user()), 'Released. Everybody with an account has been told their payslip is ready.');
    }

    public function void(VoidPayrollRunRequest $request, PayrollRun $payrollRun): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->void($payrollRun, $request->validated('reason'), $request->user()), 'Voided. Its loan repayments were given back.');
    }

    public function register(PayrollRun $payrollRun, string $format, PayrollSpreadsheets $sheets, PayrollDocuments $documents): StreamedResponse|HttpResponse
    {
        return match ($format) {
            'xlsx' => $sheets->registerXlsx($payrollRun),
            'csv' => $sheets->registerCsv($payrollRun),
            default => response($documents->register($payrollRun), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.PayrollDocuments::filename($payrollRun, 'register', 'pdf').'"',
                'Cache-Control' => 'no-store, private',
            ]),
        };
    }

    public function bank(PayrollRun $payrollRun, PayrollSpreadsheets $sheets): StreamedResponse
    {
        abort_if($payrollRun->status === 'void', 404);

        return $sheets->bankCsv($payrollRun);
    }

    public function payslips(PayrollRun $payrollRun, PayrollDocuments $documents): BinaryFileResponse
    {
        abort_if($payrollRun->payslips()->doesntExist(), 404);

        return response()
            ->download($documents->zip($payrollRun), PayrollDocuments::filename($payrollRun, 'payslips', 'zip'), ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private'])
            ->deleteFileAfterSend();
    }

    private function attempt(callable $step, string $message): RedirectResponse
    {
        try {
            $step();
            Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        } catch (PayrollException $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);
        }

        return back();
    }
}
