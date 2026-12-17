<?php

namespace App\Support\Payroll;

use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Support\Documents\DocumentRenderer;
use App\Support\OrganizationClock;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Payroll's printed papers (ADR 0118), under the company's letterhead: a
 * payslip, every payslip of a run in one ZIP, the run's register, and daily
 * time records (ADR 0122), a page per person.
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
     * Daily time records, one person to a page, portrait, for signing.
     *
     * @param  list<array<string, mixed>>  $cards  From {@see TimeRecords::for()}.
     */
    public function timeRecords(array $cards, string $from, string $to): string
    {
        return $this->documents->render('documents.time-record', [
            'cards' => $cards,
            'period' => TimeRecords::periodLabel($from, $to),
            'generated' => OrganizationClock::now()->format('F j, Y, g:i A'),
        ]);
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

    /**
     * "dtr-2026-12-01-to-2026-12-15.pdf", with whose it is when it is one
     * person's: "dtr-emp-0042-2026-12-01-to-2026-12-15.pdf".
     */
    public static function timeRecordsFilename(string $from, string $to, string $extension, ?string $who = null): string
    {
        return 'dtr-'.($who !== null && $who !== '' ? Str::slug($who).'-' : '')."{$from}-to-{$to}.{$extension}";
    }

    public static function filename(PayrollRun $run, string $what, string $extension): string
    {
        return Str::lower($run->reference)."-{$what}.{$extension}";
    }
}
