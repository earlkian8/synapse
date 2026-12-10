<?php

namespace App\Support\Payroll;

use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Support\Documents\DocumentRenderer;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Payroll's printed papers (ADR 0118), under the company's letterhead: a
 * payslip, every payslip of a run in one ZIP, and the run's register.
 */
class PayrollDocuments
{
    public function __construct(private readonly DocumentRenderer $documents) {}

    public function payslip(Payslip $payslip): string
    {
        return $this->documents->render('documents.payslip', ['slip' => PayslipPresenter::present($payslip)]);
    }

    public function register(PayrollRun $run): string
    {
        $run->loadMissing('payslips.lines');

        return $this->documents->render('documents.payroll-register', [
            'run' => $run,
            'rows' => PayrollRegister::rows($run),
            'columns' => PayrollRegister::columns($run),
            'totals' => PayrollRegister::totals($run),
        ], 'landscape');
    }

    /**
     * Every payslip of a run, one PDF each, in a ZIP written to a temporary
     * file the caller sends and deletes.
     */
    public function zip(PayrollRun $run): string
    {
        $path = tempnam(sys_get_temp_dir(), 'payslips');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not start the payslips archive.');
        }

        $used = [];

        foreach ($run->payslips()->with(['run', 'lines'])->get() as $payslip) {
            $name = self::payslipFilename($payslip);
            $used[$name] = ($used[$name] ?? 0) + 1;
            $zip->addFromString($used[$name] > 1 ? Str::replaceLast('.pdf', "-{$used[$name]}.pdf", $name) : $name, $this->payslip($payslip));
        }

        $zip->close();

        return $path;
    }

    public static function payslipFilename(Payslip $payslip): string
    {
        $payslip->loadMissing('run');

        return 'payslip-'.Str::lower($payslip->run->reference).'-'.Str::slug($payslip->employee['employee_no'] ?? $payslip->name()).'.pdf';
    }

    public static function filename(PayrollRun $run, string $what, string $extension): string
    {
        return Str::lower($run->reference)."-{$what}.{$extension}";
    }
}
