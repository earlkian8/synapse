<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Queries\PayrollScreens;
use App\Support\Payroll\PayrollDocuments;
use App\Support\Payroll\PayslipPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My payslips (ADR 0118), `payroll.view-own`: one's own payslips of released
 * runs, and their PDFs. Anybody else's, or one not released yet, is a 404 —
 * whatever else the person may see.
 */
class MyPayslipController extends Controller
{
    public function index(Request $request, PayrollScreens $screens): Response
    {
        return Inertia::render('payroll/me', $screens->mine($request->user()));
    }

    public function show(Request $request, Payslip $payslip): Response
    {
        $this->own($request, $payslip);

        if ($payslip->viewed_at === null) {
            $payslip->forceFill(['viewed_at' => now()])->saveQuietly();
        }

        return Inertia::render('payroll/my-payslip', ['payslip' => PayslipPresenter::present($payslip)]);
    }

    public function pdf(Request $request, Payslip $payslip, PayrollDocuments $documents): HttpResponse
    {
        $this->own($request, $payslip);

        return response($documents->payslip($payslip), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.PayrollDocuments::payslipFilename($payslip).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function own(Request $request, Payslip $payslip): void
    {
        $employeeId = $request->user()->employee()->value('id');

        abort_unless($employeeId !== null && $payslip->employee_id === $employeeId && $payslip->run?->status === 'released', 404);
    }
}
