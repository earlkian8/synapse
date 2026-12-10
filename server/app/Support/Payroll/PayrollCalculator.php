<?php

namespace App\Support\Payroll;

use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayItem;
use App\Queries\AttendanceRangeQuery;
use Carbon\CarbonImmutable;

/**
 * Works out one payslip (ADR 0118) from the days the attendance module judged,
 * by the {@see PayrollRules} of the run. It reads the same day matrix as the
 * attendance screens ({@see AttendanceRangeQuery}), so pay and the time records
 * cannot disagree about a day.
 *
 * **Rates.** A monthly-rated person's daily rate is the salary × 12 ÷ the
 * days-per-year factor; a daily-rated person's monthly equivalent is the rate ×
 * the factor ÷ 12. The hourly rate is the daily rate ÷ the hours in a day.
 *
 * **Basic pay.** A monthly-rated person is paid the salary ÷ the runs in a month,
 * less each absence, half day and unpaid leave day at the daily rate, and less
 * the working days they were not yet, or no longer, employed. A daily-rated
 * person is paid for the days that pay: each day worked, paid leave, and a
 * regular holiday on a working day. Lateness and undertime come off both, by the
 * minute. Final pay pays everyone by the day.
 *
 * **What a worked day earns on top.** On a scheduled working day the basic
 * already pays the day, so work on a holiday earns only what the holiday adds
 * (+30% on a special day, +100% on a regular holiday). On a rest day nothing
 * pays the day, so the whole premium is paid (130%, 150%, 260%). Approved
 * overtime is paid at 125% on an ordinary day and at the day's rate × 130%
 * otherwise; overtime still waiting for sign-off is not paid. Night minutes
 * earn 10% of the day's rate. A day still to come is paid as scheduled.
 *
 * **Deductions** come in this order: the government contributions (on the
 * monthly basic, shared across the month's runs), the tax withheld on what is
 * left taxable, what HR added by hand, then the person's standing deductions
 * and loans — each of those last two only as far as the pay goes, never into a
 * negative net.
 */
final readonly class PayrollCalculator
{
    /** Statuses of a day somebody worked. */
    private const WORKED = ['present', 'late', 'undertime', 'incomplete', 'half_day'];

    /** @var array<string, string> How each kind of day reads on a payslip. */
    private const DAY_NAMES = [
        'ordinary' => 'ordinary day',
        'rest_day' => 'rest day',
        'special_day' => 'special day',
        'special_rest_day' => 'special day on a rest day',
        'regular_holiday' => 'regular holiday',
        'regular_holiday_rest_day' => 'regular holiday on a rest day',
    ];

    /** @var array<string, string> */
    private const WORK_LABELS = [
        'rest_day' => 'Rest day work',
        'special_day' => 'Special day work',
        'special_rest_day' => 'Special day work on a rest day',
        'regular_holiday' => 'Regular holiday work',
        'regular_holiday_rest_day' => 'Regular holiday work on a rest day',
    ];

    private Statutory $statutory;

    public function __construct(private PayrollRules $rules)
    {
        $this->statutory = new Statutory($rules);
    }

    /**
     * A payslip with its rates set, ready for lines.
     */
    public function start(Employee $employee): PayslipDraft
    {
        $rate = max(0.0, (float) $employee->basic_salary);
        $daily = ($employee->pay_basis ?? 'monthly') === 'daily'
            ? $rate
            : $rate * 12 / $this->rules->daysPerYear;
        $monthly = ($employee->pay_basis ?? 'monthly') === 'daily'
            ? $rate * $this->rules->daysPerYear / 12
            : $rate;

        return new PayslipDraft(round($monthly, 2), round($daily, 4), round($daily / $this->rules->hoursPerDay, 4));
    }

    /**
     * Basic pay and what the days earned on top, from the attendance cells.
     *
     * @param  list<array<string, mixed>>  $cells
     */
    public function salary(PayslipDraft $draft, Employee $employee, array $cells, ?CarbonImmutable $separatedOn, bool $byDays): void
    {
        $tally = $this->tally($cells, $employee->date_hired?->toDateString(), $separatedOn?->toDateString());
        $draft->figures = $tally['figures'];
        $daily = $draft->dailyRate;
        $hourly = $draft->hourlyRate;
        $f = $tally['figures'];

        if (($employee->pay_basis ?? 'monthly') === 'daily' || $byDays) {
            $draft->add('earning', 'basic', 'Basic pay', $f['paid_days'] * $daily, 10, $f['paid_days'], 'days', $daily, true);
        } else {
            $draft->add('earning', 'basic', 'Basic pay', $draft->monthlyRate / $this->rules->runsPerMonth(), 10, taxable: true);
            $draft->add('earning', 'not_employed', 'Working days not employed', -$f['not_employed_days'] * $daily, 11, $f['not_employed_days'], 'days', $daily, true);
            $draft->add('earning', 'absence', 'Absences', -$f['absences'] * $daily, 12, $f['absences'], 'days', $daily, true);
            $draft->add('earning', 'half_day', 'Half days', -$f['half_days'] * 0.5 * $daily, 13, $f['half_days'] * 0.5, 'days', $daily, true);
            $draft->add('earning', 'unpaid_leave', 'Unpaid leave', -$f['unpaid_leave_days'] * $daily, 14, $f['unpaid_leave_days'], 'days', $daily, true);
        }

        $draft->add('earning', 'late', 'Late', -$f['late_minutes'] / 60 * $hourly, 15, $f['late_minutes'] / 60, 'hours', $hourly, true);
        $draft->add('earning', 'undertime', 'Undertime', -$f['undertime_minutes'] / 60 * $hourly, 16, $f['undertime_minutes'] / 60, 'hours', $hourly, true);
        $this->floorBasic($draft);

        $sort = 20;
        foreach ($tally['work'] as $type => $minutes) {
            $multiplier = $this->multiplier($type);
            $covered = $minutes['covered'] ? 1.0 : 0.0;
            $extra = $multiplier - $covered;

            if ($type !== 'ordinary' && $extra > 0 && $minutes['regular'] > 0) {
                $draft->add('earning', 'premium', self::WORK_LABELS[$type].' ('.$this->percent($extra, $covered > 0).')', $minutes['regular'] / 60 * $hourly * $extra, $sort, $minutes['regular'] / 60, 'hours', $hourly * $extra, true);
            }

            if ($minutes['overtime'] > 0) {
                $factor = $type === 'ordinary' ? $this->rules->premiums['overtime'] : $multiplier * $this->rules->premiums['overtime_special'];
                $draft->add('earning', 'overtime', 'Overtime, '.self::DAY_NAMES[$type].' ('.$this->percent($factor, false).')', $minutes['overtime'] / 60 * $hourly * $factor, $sort + 1, $minutes['overtime'] / 60, 'hours', $hourly * $factor, true);
            }

            $sort += 2;
        }

        $night = 0.0;
        $nightMinutes = 0;
        foreach ($tally['work'] as $type => $minutes) {
            $night += $minutes['night'] / 60 * $hourly * $this->multiplier($type) * $this->rules->premiums['night_differential'];
            $nightMinutes += $minutes['night'];
        }
        $draft->add('earning', 'night', 'Night differential ('.$this->percent($this->rules->premiums['night_differential'], false).')', $night, 35, $nightMinutes / 60, 'hours', null, true);

        $this->warnAboutDays($draft, $f);
    }

    /**
     * The 13th month pay (P.D. 851): a twelfth of the basic pay earned, less
     * what was already paid of it — tax-free up to the ceiling left.
     */
    public function thirteenthMonth(PayslipDraft $draft, float $basicEarned, float $alreadyPaid, float $exemptLeft, bool $estimated, int $sort = 40): float
    {
        $amount = Money::round(max(0.0, $basicEarned / 12 - $alreadyPaid));
        $free = min($amount, max(0.0, $exemptLeft));

        $draft->add('earning', 'thirteenth_month', '13th month pay', $free, $sort);
        $draft->add('earning', 'thirteenth_month', '13th month pay above the tax-free ceiling', $amount - $free, $sort + 1, taxable: true);

        $draft->figures['thirteenth_month'] = [
            'basic_earned' => Money::round($basicEarned),
            'already_paid' => Money::round($alreadyPaid),
            'amount' => $amount,
            'estimated' => $estimated,
        ];

        if ($estimated) {
            $draft->warn('estimated', 'Worked out from the salary rate: there is no released payroll for this person in the period.');
        }

        return $amount;
    }

    /**
     * Unused paid leave turned into pay, at the daily rate.
     *
     * @param  list<array{name: string, days: float}>  $balances
     */
    public function leaveConversion(PayslipDraft $draft, array $balances): void
    {
        foreach ($balances as $balance) {
            if ($balance['days'] > 0) {
                $draft->add('earning', 'leave_conversion', 'Unused '.$balance['name'], $balance['days'] * $draft->dailyRate, 45, $balance['days'], 'days', $draft->dailyRate, true);
            }
        }
    }

    /**
     * The earnings among a person's standing pay items.
     *
     * @param  iterable<EmployeePayItem>  $items
     */
    public function itemEarnings(PayslipDraft $draft, iterable $items): void
    {
        foreach ($items as $item) {
            if ($item->type?->kind === 'earning') {
                $draft->add('earning', 'allowance', $item->type->name, (float) $item->amount, 50, taxable: $item->type->taxable(), extra: ['pay_item_type_id' => $item->pay_item_type_id]);
            }
        }
    }

    /**
     * Lines HR added by hand, carried over unchanged.
     *
     * @param  iterable<array<string, mixed>>  $lines
     */
    public function manual(PayslipDraft $draft, iterable $lines): void
    {
        foreach ($lines as $line) {
            $draft->lines[] = [
                'quantity' => null,
                'unit' => null,
                'rate' => null,
                'created_by' => null,
                ...$line,
                'category' => 'adjustment',
                'amount' => Money::round((float) $line['amount']),
                'pay_item_type_id' => null,
                'employee_loan_id' => null,
                'is_manual' => true,
                'is_taxable' => $line['kind'] === 'earning' && (bool) $line['is_taxable'],
                'sort' => $line['kind'] === 'earning' ? 60 : 115,
            ];
        }
    }

    /**
     * The government contributions: the month's, on the monthly basic, times the
     * share of the month this run carries.
     */
    public function contributions(PayslipDraft $draft, float $share, array $ids): void
    {
        $monthly = $draft->monthlyRate;

        if ($share <= 0 || $monthly <= 0) {
            $draft->contributions = ['share' => $share, 'monthly_basis' => $monthly];

            return;
        }

        $sss = $this->statutory->sss($monthly);
        $philhealth = $this->statutory->philhealth($monthly);
        $pagibig = $this->statutory->pagibig($monthly);
        $part = fn (float $value): float => Money::round($value * $share);

        $draft->contributions = [
            'share' => $share,
            'monthly_basis' => $monthly,
            'sss' => [
                'credit' => $sss['credit'],
                'employee' => $part($sss['employee']),
                'employer' => $part($sss['employer']),
                'ec' => $part($sss['ec']),
                'mpf_employee' => $part($sss['mpf_employee']),
                'mpf_employer' => $part($sss['mpf_employer']),
            ],
            'philhealth' => ['basis' => $philhealth['basis'], 'employee' => $part($philhealth['employee']), 'employer' => $part($philhealth['employer'])],
            'pagibig' => ['basis' => $pagibig['basis'], 'employee' => $part($pagibig['employee']), 'employer' => $part($pagibig['employer'])],
        ];

        // Each share only as far as the pay goes: a period with nothing earned
        // has nothing to withhold from. What was taken is what is remitted.
        foreach (['sss' => ['SSS', 100], 'philhealth' => ['PhilHealth', 101], 'pagibig' => ['Pag-IBIG', 102]] as $agency => [$name, $sort]) {
            $wanted = $draft->contributions[$agency]['employee'];
            $taken = Money::round(min($wanted, max(0.0, $draft->net())));
            $draft->add('deduction', $agency, "{$name} contribution", $taken, $sort);

            if ($taken < $wanted) {
                $draft->contributions[$agency]['employee'] = $taken;
                $draft->warn('short', "{$name} contribution: only ".Money::format($taken).' of '.Money::format($wanted).' could be withheld; the pay ran out. Collect the rest from the employee.');
            }
        }

        $c = $draft->contributions;
        $draft->employerCost = Money::sum([$c['sss']['employer'], $c['sss']['ec'], $c['philhealth']['employer'], $c['pagibig']['employer']]);

        $missing = array_keys(array_filter(['SSS' => $ids['sss_no'] ?? null, 'PhilHealth' => $ids['philhealth_no'] ?? null, 'Pag-IBIG' => $ids['pagibig_no'] ?? null], fn (mixed $value): bool => blank($value)));

        if ($missing !== []) {
            $names = count($missing) > 1 ? implode(', ', array_slice($missing, 0, -1)).' or '.end($missing) : $missing[0];
            $draft->warn('missing_ids', "No {$names} number on the employee record, so the remittance list will show a blank.");
        }
    }

    /**
     * The tax to withhold. A run in the year's course withholds by the period
     * (annualised by the runs in a year). Given the year so far — on final pay —
     * the year is settled instead, as BIR asks on separation: the tax on the
     * year's taxable pay, less what was already withheld from it; a negative
     * result is refunded.
     *
     * @param  array{taxable: float, withheld: float}|null  $yearToDate
     */
    public function tax(PayslipDraft $draft, ?array $yearToDate = null): void
    {
        if ($yearToDate === null) {
            $draft->add('deduction', 'tax', 'Withholding tax', $this->statutory->withholding($draft->taxable()), 110);

            return;
        }

        $annualTaxable = Money::round($yearToDate['taxable'] + $draft->taxable());
        $due = Money::round($this->statutory->annualTax($annualTaxable) - $yearToDate['withheld']);

        $draft->figures['annualised_tax'] = [
            'taxable' => $annualTaxable,
            'tax' => $this->statutory->annualTax($annualTaxable),
            'withheld' => Money::round($yearToDate['withheld']),
        ];

        if ($due >= 0) {
            $draft->add('deduction', 'tax', 'Withholding tax (the year settled)', $due, 110);
        } else {
            $draft->add('earning', 'tax_refund', 'Tax refund (the year settled)', -$due, 48);
        }
    }

    /**
     * The deductions among a person's standing pay items, as far as the pay goes.
     *
     * @param  iterable<EmployeePayItem>  $items
     */
    public function itemDeductions(PayslipDraft $draft, iterable $items): void
    {
        foreach ($items as $item) {
            if ($item->type?->kind !== 'deduction') {
                continue;
            }

            $wanted = Money::round((float) $item->amount);
            $taken = min($wanted, max(0.0, $draft->net()));
            $draft->add('deduction', 'deduction', $item->type->name, $taken, 120, extra: ['pay_item_type_id' => $item->pay_item_type_id]);

            if ($taken < $wanted) {
                $draft->warn('short', $item->type->name.': only '.Money::format($taken).' of '.Money::format($wanted).' could be taken; the pay ran out.');
            }
        }
    }

    /**
     * Loan repayments: the amortization, or what is left of the loan, as far as
     * the pay goes. `$settle` takes the whole balance (final pay).
     *
     * @param  iterable<array{loan: EmployeeLoan, balance: float}>  $loans
     */
    public function loans(PayslipDraft $draft, iterable $loans, bool $settle = false): void
    {
        foreach ($loans as ['loan' => $loan, 'balance' => $balance]) {
            $wanted = Money::round($settle ? $balance : min((float) $loan->amortization, $balance));
            $taken = min($wanted, max(0.0, $draft->net()));
            $label = $loan->label().($loan->reference_no ? " ({$loan->reference_no})" : '');
            $draft->add('deduction', 'loan', $label, $taken, 130, extra: ['employee_loan_id' => $loan->id]);

            if ($taken < $wanted) {
                $draft->warn('short', $label.': only '.Money::format($taken).' of '.Money::format($wanted).' could be taken; the pay ran out.');
            }
        }
    }

    /**
     * The last word on a payslip: a negative net is called out, since it stops
     * the run being approved.
     *
     * @param  array<string, mixed>  $person
     */
    public function finish(PayslipDraft $draft, array $person): void
    {
        if (blank($person['bank_account_no'] ?? null)) {
            $draft->warn('missing_bank', 'No bank account on the employee record, so this pay is left out of the bank file.');
        }

        if ($draft->net() < 0) {
            $draft->warn('negative_net', 'Deductions are more than the pay: net is '.Money::format($draft->net()).'. Change an adjustment before approving.');
        }
    }

    // ── The days ─────────────────────────────────────────────────────────────

    /**
     * Count the days and minutes that pay, from the cells.
     *
     * @param  list<array<string, mixed>>  $cells
     * @return array{figures: array<string, int|float>, work: array<string, array{covered: bool, regular: int, overtime: int, night: int}>}
     */
    private function tally(array $cells, ?string $hired, ?string $separated): array
    {
        $f = [
            'days_worked' => 0, 'paid_days' => 0.0, 'absences' => 0.0, 'half_days' => 0,
            'paid_leave_days' => 0.0, 'unpaid_leave_days' => 0.0, 'regular_holidays' => 0,
            'late_minutes' => 0, 'undertime_minutes' => 0, 'overtime_minutes' => 0,
            'unapproved_overtime_minutes' => 0, 'night_minutes' => 0, 'rest_day_minutes' => 0,
            'holiday_minutes' => 0, 'incomplete_days' => 0, 'future_days' => 0, 'not_employed_days' => 0,
        ];
        $work = [];

        foreach ($cells as $cell) {
            $date = (string) $cell['date'];
            $working = (bool) ($cell['is_working_day'] ?? true);
            $holiday = $cell['holiday_type'] ?? null;
            $nonWorkingHoliday = in_array($holiday, ['regular', 'special_non_working'], true);
            $scheduled = $working && ! $nonWorkingHoliday;
            $regularHolidayPaid = $working && $holiday === 'regular';

            if (($hired !== null && $date < $hired) || ($separated !== null && $date > $separated)) {
                $f['not_employed_days'] += $working ? 1 : 0;

                continue;
            }

            if ($cell['is_future'] ?? false) {
                $f['future_days'] += $scheduled ? 1 : 0;
                $f['paid_days'] += ($scheduled || $regularHolidayPaid) ? 1 : 0;

                continue;
            }

            $status = $cell['status'] ?? null;

            switch ($status) {
                case 'present':
                case 'late':
                case 'undertime':
                case 'incomplete':
                    $f['days_worked']++;
                    $f['paid_days'] += $working ? 1 : 0;
                    $f['late_minutes'] += (int) ($cell['late_minutes'] ?? 0);
                    $f['undertime_minutes'] += (int) ($cell['undertime_minutes'] ?? 0);
                    $f['incomplete_days'] += $status === 'incomplete' ? 1 : 0;
                    $f['regular_holidays'] += $regularHolidayPaid ? 1 : 0;
                    break;
                case 'half_day':
                    $f['days_worked']++;
                    $f['half_days']++;
                    $f['paid_days'] += $working ? 0.5 : 0;
                    break;
                case 'absent':
                    $f['absences'] += $scheduled ? 1 : 0;
                    break;
                case 'on_leave':
                    if ($scheduled) {
                        $leave = $cell['leave'] ?? ['paid' => true, 'half_day' => false];
                        $portion = $leave['half_day'] ? 0.5 : 1.0;
                        $f[$leave['paid'] ? 'paid_leave_days' : 'unpaid_leave_days'] += $portion;
                        $f['paid_days'] += $leave['paid'] ? $portion : 0;
                        // The other half of a half-day leave with no punches was not worked.
                        $f['absences'] += $leave['half_day'] ? 0.5 : 0;
                    } elseif ($regularHolidayPaid) {
                        $f['paid_days']++;
                        $f['regular_holidays']++;
                    }
                    break;
                case 'holiday':
                    if ($regularHolidayPaid) {
                        $f['paid_days']++;
                        $f['regular_holidays']++;
                    }
                    break;
            }

            if (in_array($status, self::WORKED, true) && (int) ($cell['worked_minutes'] ?? 0) > 0) {
                $type = $this->dayType($holiday, $working);
                $work[$type] ??= ['covered' => $working, 'regular' => 0, 'overtime' => 0, 'night' => 0];
                $work[$type]['regular'] += (int) ($cell['regular_minutes'] ?? 0);
                $work[$type]['overtime'] += (int) ($cell['approved_overtime_minutes'] ?? 0);
                $work[$type]['night'] += (int) ($cell['night_minutes'] ?? 0);

                $f['overtime_minutes'] += (int) ($cell['approved_overtime_minutes'] ?? 0);
                $f['unapproved_overtime_minutes'] += max(0, (int) ($cell['overtime_minutes'] ?? 0) - (int) ($cell['approved_overtime_minutes'] ?? 0));
                $f['night_minutes'] += (int) ($cell['night_minutes'] ?? 0);
                $f['rest_day_minutes'] += (int) ($cell['rest_day_minutes'] ?? 0);
                $f['holiday_minutes'] += (int) ($cell['holiday_minutes'] ?? 0);
            }
        }

        // Ordinary days first, then by how much they pay.
        uksort($work, fn (string $a, string $b): int => array_search($a, array_keys(self::DAY_NAMES), true) <=> array_search($b, array_keys(self::DAY_NAMES), true));

        return ['figures' => $f, 'work' => $work];
    }

    private function dayType(?string $holiday, bool $working): string
    {
        return match ($holiday) {
            'regular' => $working ? 'regular_holiday' : 'regular_holiday_rest_day',
            'special_non_working' => $working ? 'special_day' : 'special_rest_day',
            default => $working ? 'ordinary' : 'rest_day',
        };
    }

    private function multiplier(string $type): float
    {
        return $type === 'ordinary' ? 1.0 : $this->rules->premiums[$type];
    }

    /** "130%", or "+30%" for what is paid on top of a day the basic covers. */
    private function percent(float $factor, bool $onTop): string
    {
        $value = rtrim(rtrim(number_format($factor * 100, 2, '.', ''), '0'), '.');

        return ($onTop ? '+' : '').$value.'%';
    }

    /**
     * Basic pay never goes below zero: when the deductions from it are more
     * than it, the last of them are cut back to meet it.
     */
    private function floorBasic(PayslipDraft $draft): void
    {
        $basic = array_filter($draft->lines, fn (array $line): bool => in_array($line['category'], ['basic', 'not_employed', 'absence', 'half_day', 'unpaid_leave', 'late', 'undertime'], true));
        $over = -Money::sum(array_column($basic, 'amount'));

        if ($over <= 0) {
            return;
        }

        foreach (array_reverse(array_keys($basic)) as $index) {
            $amount = $draft->lines[$index]['amount'];

            if ($amount >= 0 || $over <= 0) {
                continue;
            }

            $cut = min(-$amount, $over);
            $draft->lines[$index]['amount'] = Money::round($amount + $cut);
            $over = Money::round($over - $cut);

            if ($draft->lines[$index]['amount'] == 0.0) {
                unset($draft->lines[$index]);
            }
        }

        $draft->lines = array_values($draft->lines);
        $draft->warn('basic_floor', 'Absences and lateness were more than the basic pay for the period; they were taken only as far as it.');
    }

    /**
     * @param  array<string, int|float>  $f
     */
    private function warnAboutDays(PayslipDraft $draft, array $f): void
    {
        if ($f['future_days'] > 0) {
            $draft->warn('future_days', self::days($f['future_days']).' of the period '.($f['future_days'] == 1 ? 'has' : 'have').' not happened yet and '.($f['future_days'] == 1 ? 'is' : 'are').' paid as scheduled. Recompute after the period closes.');
        }

        if ($f['incomplete_days'] > 0) {
            $draft->warn('incomplete', self::days($f['incomplete_days']).' without a clock-out '.($f['incomplete_days'] == 1 ? 'is' : 'are').' paid as worked. Correct the time record if it was not.');
        }

        if ($f['unapproved_overtime_minutes'] > 0) {
            $draft->warn('unapproved_overtime', self::hours($f['unapproved_overtime_minutes']).' of overtime '.($f['unapproved_overtime_minutes'] == 60 ? 'is' : 'are').' waiting for sign-off and not paid. Sign the days off in Attendance, then recompute.');
        }
    }

    private static function days(float|int $days): string
    {
        $value = rtrim(rtrim(number_format($days, 1), '0'), '.');

        return $value.' '.($days == 1 ? 'day' : 'days');
    }

    private static function hours(int $minutes): string
    {
        $value = rtrim(rtrim(number_format($minutes / 60, 2), '0'), '.');

        return $value.' '.($minutes == 60 ? 'hour' : 'hours');
    }
}
