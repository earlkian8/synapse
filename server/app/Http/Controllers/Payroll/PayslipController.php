<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\PayslipLineRequest;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Support\Payroll\PayrollDocuments;
use App\Support\Payroll\PayrollException;
use App\Support\Payroll\PayrollWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;

/**
 * One payslip in a run, HR's side (ADR 0118): its PDF, and — while the run is a
 * draft — working it out again, taking the person out, and the lines HR adds
 * or removes by hand.
 */
class PayslipController extends Controller
{
    public function __construct(private readonly PayrollWorkflow $workflow) {}

    public function pdf(Payslip $payslip, PayrollDocuments $documents): Response
    {
        return response($documents->payslip($payslip), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.PayrollDocuments::payslipFilename($payslip).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function recompute(Request $request, Payslip $payslip): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->recompute($payslip->run, $request->user(), [$payslip->employee_id]), "Recomputed {$payslip->name()}'s payslip.");
    }

    public function destroy(Payslip $payslip): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->removePayslip($payslip), "{$payslip->name()} was taken out of the run.");
    }

    public function storeLine(PayslipLineRequest $request, Payslip $payslip): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->addAdjustment($payslip, $request->validated(), $request->user()), 'Added. The payslip was worked out again around it.');
    }

    public function destroyLine(Request $request, PayslipLine $payslipLine): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->removeAdjustment($payslipLine, $request->user()), 'Removed.');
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
