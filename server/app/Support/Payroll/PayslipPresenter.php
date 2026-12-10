<?php

namespace App\Support\Payroll;

use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;

/**
 * One payslip as every screen shows it (ADR 0118): HR's drawer, the person's
 * own page, the app and the printed slip all read this shape, so they cannot
 * disagree about a line.
 *
 * What only HR sees — the warnings and the run's working — is added by
 * `$forHr`; a person reading their own payslip gets the pay, the days behind
 * it and the employer's share, nothing about how HR got there.
 */
final class PayslipPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(Payslip $payslip, bool $forHr = false): array
    {
        $payslip->loadMissing(['run', 'lines']);
        $run = $payslip->run;
        $lines = $payslip->lines->map(fn (PayslipLine $line): array => self::line($line));

        return [
            'hashid' => $payslip->hashid,
            'run' => self::run($run),
            'employee' => $payslip->employee,
            'employee_id' => $forHr ? $payslip->employee_id : null,
            'period_start' => $payslip->period_start->toDateString(),
            'period_end' => $payslip->period_end->toDateString(),
            'pay_basis' => $payslip->pay_basis,
            'rate' => (float) $payslip->rate,
            'daily_rate' => round((float) $payslip->daily_rate, 2),
            'hourly_rate' => round((float) $payslip->hourly_rate, 2),
            'earnings' => $lines->where('kind', 'earning')->values(),
            'deductions' => $lines->where('kind', 'deduction')->values(),
            'gross' => (float) $payslip->gross,
            'taxable' => (float) $payslip->taxable,
            'total_deductions' => (float) $payslip->deductions,
            'net' => (float) $payslip->net,
            'employer_cost' => (float) $payslip->employer_cost,
            'contributions' => $payslip->contributions ?? [],
            'figures' => $payslip->attendance ?? [],
            'warnings' => $forHr ? ($payslip->warnings ?? []) : [],
            'viewed_at' => $forHr ? $payslip->viewed_at?->toIso8601String() : null,
        ];
    }

    /**
     * A payslip as a row of a list: who, and the three figures.
     *
     * @return array<string, mixed>
     */
    public static function row(Payslip $payslip): array
    {
        return [
            'hashid' => $payslip->hashid,
            'employee_id' => $payslip->employee_id,
            'name' => $payslip->name(),
            'employee_no' => $payslip->employee['employee_no'] ?? null,
            'department' => $payslip->employee['department'] ?? null,
            'position' => $payslip->employee['position'] ?? null,
            'initials' => $payslip->person?->initials() ?? mb_strtoupper(mb_substr($payslip->name(), 0, 1)),
            'photo' => $payslip->person?->photo_url,
            'pay_basis' => $payslip->pay_basis,
            'days_worked' => $payslip->attendance['days_worked'] ?? null,
            'gross' => (float) $payslip->gross,
            'deductions' => (float) $payslip->deductions,
            'net' => (float) $payslip->net,
            'employer_cost' => (float) $payslip->employer_cost,
            'warnings' => count($payslip->warnings ?? []),
            'warning_codes' => array_values(array_unique(array_column($payslip->warnings ?? [], 'code'))),
            'has_bank' => filled($payslip->employee['bank_account_no'] ?? null),
            'viewed' => $payslip->viewed_at !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function run(PayrollRun $run): array
    {
        return [
            'hashid' => $run->hashid,
            'reference' => $run->reference,
            'kind' => $run->kind,
            'kind_label' => $run->kindLabel(),
            'status' => $run->status,
            'period_start' => $run->period_start->toDateString(),
            'period_end' => $run->period_end->toDateString(),
            'period_label' => $run->periodLabel(),
            'pay_date' => $run->pay_date->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function line(PayslipLine $line): array
    {
        return [
            'id' => $line->id,
            'kind' => $line->kind,
            'category' => $line->category,
            'label' => $line->label,
            'quantity' => $line->quantity === null ? null : (float) $line->quantity,
            'unit' => $line->unit,
            'rate' => $line->rate === null ? null : round((float) $line->rate, 2),
            'amount' => (float) $line->amount,
            'is_taxable' => $line->is_taxable,
            'is_manual' => $line->is_manual,
        ];
    }
}
