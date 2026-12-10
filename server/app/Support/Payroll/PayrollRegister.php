<?php

namespace App\Support\Payroll;

use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;

/**
 * A run's payroll register (ADR 0118): one row per person, the lines of their
 * payslip summed into columns, and the run's totals. The Excel, CSV and PDF
 * copies all read these rows, so they cannot disagree.
 *
 * A money column that is zero for everybody is left out (no "13th month" on a
 * regular run); who, the gross, the deductions and the net are always there.
 */
final class PayrollRegister
{
    /**
     * The money columns: which line categories each sums, of which kind.
     *
     * @var array<string, array{label: string, kind: string, categories: list<string>, always?: bool}>
     */
    public const MONEY = [
        'basic' => ['label' => 'Basic pay', 'kind' => 'earning', 'categories' => PayslipLine::BASIC, 'always' => true],
        'overtime' => ['label' => 'Overtime', 'kind' => 'earning', 'categories' => ['overtime']],
        'premiums' => ['label' => 'Premiums & night diff.', 'kind' => 'earning', 'categories' => ['premium', 'night']],
        'allowances' => ['label' => 'Allowances', 'kind' => 'earning', 'categories' => ['allowance']],
        'thirteenth' => ['label' => '13th month', 'kind' => 'earning', 'categories' => ['thirteenth_month']],
        'leave' => ['label' => 'Leave conversion', 'kind' => 'earning', 'categories' => ['leave_conversion']],
        'other_earnings' => ['label' => 'Other earnings', 'kind' => 'earning', 'categories' => ['adjustment', 'tax_refund']],
        'gross' => ['label' => 'Gross pay', 'kind' => 'total', 'categories' => [], 'always' => true],
        'sss' => ['label' => 'SSS', 'kind' => 'deduction', 'categories' => ['sss']],
        'philhealth' => ['label' => 'PhilHealth', 'kind' => 'deduction', 'categories' => ['philhealth']],
        'pagibig' => ['label' => 'Pag-IBIG', 'kind' => 'deduction', 'categories' => ['pagibig']],
        'tax' => ['label' => 'Withholding tax', 'kind' => 'deduction', 'categories' => ['tax']],
        'loans' => ['label' => 'Loans', 'kind' => 'deduction', 'categories' => ['loan']],
        'other_deductions' => ['label' => 'Other deductions', 'kind' => 'deduction', 'categories' => ['deduction', 'adjustment']],
        'deductions' => ['label' => 'Total deductions', 'kind' => 'total', 'categories' => [], 'always' => true],
        'net' => ['label' => 'Net pay', 'kind' => 'total', 'categories' => [], 'always' => true],
        'employer' => ['label' => 'Employer share', 'kind' => 'total', 'categories' => []],
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public static function rows(PayrollRun $run): array
    {
        $run->loadMissing('payslips.lines');

        return $run->payslips
            ->sortBy(fn (Payslip $p): string => mb_strtolower($p->name()))
            ->map(function (Payslip $payslip): array {
                $row = [
                    'employee_no' => $payslip->employee['employee_no'] ?? null,
                    'name' => $payslip->name(),
                    'department' => $payslip->employee['department'] ?? null,
                    'position' => $payslip->employee['position'] ?? null,
                    'pay_basis' => $payslip->pay_basis === 'daily' ? 'Daily' : 'Monthly',
                    'rate' => (float) $payslip->rate,
                    'days_worked' => $payslip->attendance['days_worked'] ?? null,
                    'bank_account_no' => $payslip->employee['bank_account_no'] ?? null,
                ];

                foreach (self::MONEY as $key => $column) {
                    $row[$key] = match ($key) {
                        'gross' => (float) $payslip->gross,
                        'deductions' => (float) $payslip->deductions,
                        'net' => (float) $payslip->net,
                        'employer' => (float) $payslip->employer_cost,
                        default => Money::sum($payslip->lines
                            ->filter(fn (PayslipLine $l): bool => $l->kind === $column['kind'] && in_array($l->category, $column['categories'], true))
                            ->pluck('amount')),
                    };
                }

                return $row;
            })
            ->values()
            ->all();
    }

    /**
     * The columns this run's register shows, in order: who, then the money.
     *
     * @return list<array{key: string, label: string, money: bool}>
     */
    public static function columns(PayrollRun $run): array
    {
        $totals = self::totals($run);
        $who = [
            ['key' => 'employee_no', 'label' => 'Employee no.', 'money' => false],
            ['key' => 'name', 'label' => 'Name', 'money' => false],
            ['key' => 'department', 'label' => 'Department', 'money' => false],
        ];

        $money = collect(self::MONEY)
            ->filter(fn (array $column, string $key): bool => ($column['always'] ?? false) || ($totals[$key] ?? 0) != 0)
            ->map(fn (array $column, string $key): array => ['key' => $key, 'label' => $column['label'], 'money' => true])
            ->values()
            ->all();

        return [...$who, ...$money];
    }

    /**
     * @return array<string, float>
     */
    public static function totals(PayrollRun $run): array
    {
        $rows = collect(self::rows($run));

        return collect(array_keys(self::MONEY))->mapWithKeys(fn (string $key): array => [$key => Money::sum($rows->pluck($key))])->all();
    }
}
