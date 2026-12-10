<?php

use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollCalculator;
use App\Support\Payroll\PayrollPeriods;
use App\Support\Payroll\PayrollRules;
use App\Support\Payroll\PayslipDraft;
use App\Support\Payroll\Statutory;
use Carbon\CarbonImmutable;

/*
| ADR 0118 — the arithmetic of a payslip, on the 2025 tables and the Labor Code
| premiums. Every figure here is worked by hand in the comment beside it.
|
| A ₱26,100 monthly rate on 261 days a year and 8 hours a day is ₱1,200 a day and
| ₱150 an hour: round numbers, so each line can be checked at a glance.
*/

function prRules(array $overrides = []): PayrollRules
{
    return PayrollRules::fromArray($overrides);
}

function prEmployee(float $rate = 26100, string $basis = 'monthly', ?string $hired = '2020-01-01'): Employee
{
    return new Employee(['basic_salary' => $rate, 'pay_basis' => $basis, 'date_hired' => $hired]);
}

/** One attendance cell, as the attendance range query gives it. */
function prCell(string $date, ?string $status, array $extra = []): array
{
    return [
        'date' => $date,
        'status' => $status,
        'holiday_type' => null,
        'is_working_day' => true,
        'leave' => null,
        'worked_minutes' => in_array($status, ['present', 'late', 'undertime', 'incomplete'], true) ? 480 : 0,
        'regular_minutes' => in_array($status, ['present', 'late', 'undertime', 'incomplete'], true) ? 480 : 0,
        'late_minutes' => 0,
        'undertime_minutes' => 0,
        'overtime_minutes' => 0,
        'approved_overtime_minutes' => 0,
        'night_minutes' => 0,
        'rest_day_minutes' => 0,
        'holiday_minutes' => 0,
        'is_future' => false,
        ...$extra,
    ];
}

/** @return array<string, float> category => amount */
function prLines(PayslipDraft $draft): array
{
    $sums = [];

    foreach ($draft->lines as $line) {
        $sums[$line['category']] = Money::round(($sums[$line['category']] ?? 0) + $line['amount']);
    }

    return $sums;
}

// ── The tables ───────────────────────────────────────────────────────────────

test('SSS takes 5% and 10% of the salary credit, with the MPF part and the EC', function () {
    $sss = new Statutory(prRules());

    // ₱30,000 → credit ₱30,000: 1,500 / 3,000; MPF on the ₱10,000 above ₱20,000.
    expect($sss->sss(30000))->toBe(['credit' => 30000.0, 'employee' => 1500.0, 'employer' => 3000.0, 'ec' => 30.0, 'mpf_employee' => 500.0, 'mpf_employer' => 1000.0])
        // ₱5,240 rounds down to the ₱5,000 credit; ₱5,250 up to ₱5,500.
        ->and($sss->sss(5240)['credit'])->toBe(5000.0)
        ->and($sss->sss(5250)['credit'])->toBe(5500.0)
        // Under ₱15,000 the EC is ₱10; past ₱35,000 the credit stops.
        ->and($sss->sss(12000)['ec'])->toBe(10.0)
        ->and($sss->sss(80000)['credit'])->toBe(35000.0)
        ->and($sss->sss(0)['employee'])->toBe(0.0);
});

test('PhilHealth is 5% of the salary between ₱10,000 and ₱100,000, shared equally', function () {
    $ph = new Statutory(prRules());

    expect($ph->philhealth(30000))->toBe(['basis' => 30000.0, 'employee' => 750.0, 'employer' => 750.0])
        ->and($ph->philhealth(8000)['employee'])->toBe(250.0)      // floor: 10,000 × 5% ÷ 2
        ->and($ph->philhealth(150000)['employee'])->toBe(2500.0)   // ceiling: 100,000 × 5% ÷ 2
        // An odd centavo goes to the employer: 21,111.11 × 5% = 1,055.56.
        ->and($ph->philhealth(21111.11))->toBe(['basis' => 21111.11, 'employee' => 527.78, 'employer' => 527.78]);
});

test('Pag-IBIG is 2% each up to ₱10,000, and 1% from someone earning ₱1,500 or less', function () {
    $pi = new Statutory(prRules());

    expect($pi->pagibig(30000))->toBe(['basis' => 10000.0, 'employee' => 200.0, 'employer' => 200.0])
        ->and($pi->pagibig(1500))->toBe(['basis' => 1500.0, 'employee' => 15.0, 'employer' => 30.0]);
});

test('tax follows the TRAIN table, and a run withholds its share of the year', function () {
    $tax = new Statutory(prRules());

    expect($tax->annualTax(250000))->toBe(0.0)
        ->and($tax->annualTax(400000))->toBe(22500.0)
        ->and($tax->annualTax(500000))->toBe(42500.0)       // 22,500 + 20% × 100,000
        ->and($tax->annualTax(2500000))->toBe(552500.0)     // 402,500 + 30% × 500,000
        // Twice a month: ₱25,000 × 24 = ₱600,000 → ₱62,500 a year → ₱2,604.17 a run.
        ->and($tax->withholding(25000))->toBe(2604.17)
        // Monthly: the same ₱25,000 is ₱300,000 a year → ₱7,500 → ₱625.
        ->and((new Statutory(prRules(['frequency' => 'monthly'])))->withholding(25000))->toBe(625.0);
});

test('periods follow the pay schedule, and contributions split across the month or wait for its last run', function () {
    $semi = new PayrollPeriods(prRules(['frequency' => 'semi_monthly', 'first_cutoff_day' => 15, 'pay_day_lag' => 5]));
    [$start, $end] = $semi->containing(CarbonImmutable::parse('2026-11-20'));

    expect([$start->toDateString(), $end->toDateString()])->toBe(['2026-11-16', '2026-11-30'])
        ->and($semi->before(CarbonImmutable::parse('2026-11-20'))[0]->toDateString())->toBe('2026-11-01')
        ->and($semi->payDate($end)->toDateString())->toBe('2026-12-05')
        ->and($semi->contributionShare($end))->toBe(0.5);

    $last = new PayrollPeriods(prRules(['frequency' => 'semi_monthly', 'contribution_timing' => 'last']));

    expect($last->contributionShare(CarbonImmutable::parse('2026-11-15')))->toBe(0.0)
        ->and($last->contributionShare(CarbonImmutable::parse('2026-11-30')))->toBe(1.0);
});

// ── A payslip ────────────────────────────────────────────────────────────────

test('a monthly-rated person is paid half the month, less absences and lateness', function () {
    $calc = new PayrollCalculator(prRules());
    $employee = prEmployee();
    $draft = $calc->start($employee);

    $calc->salary($draft, $employee, [
        prCell('2026-11-16', 'present'),
        prCell('2026-11-17', 'late', ['late_minutes' => 30]),
        prCell('2026-11-18', 'absent'),
        prCell('2026-11-21', null, ['is_working_day' => false]),   // a rest day, nobody came
    ], null, false);

    expect($draft->dailyRate)->toBe(1200.0)
        ->and($draft->hourlyRate)->toBe(150.0)
        ->and(prLines($draft))->toEqual([
            'basic' => 13050.0,     // 26,100 ÷ 2
            'absence' => -1200.0,   // a day
            'late' => -75.0,        // half an hour
        ])
        ->and($draft->gross())->toBe(11775.0);
});

test('work on a rest day pays the whole 130%; on a holiday the basic already covers, only what is on top', function () {
    $calc = new PayrollCalculator(prRules());
    $employee = prEmployee();
    $draft = $calc->start($employee);

    $calc->salary($draft, $employee, [
        // Saturday, a rest day: 8 h × 150 × 1.30.
        prCell('2026-11-21', 'present', ['is_working_day' => false]),
        // A regular holiday on a working day, worked: 8 h × 150 × (2.00 − 1.00).
        prCell('2026-11-30', 'present', ['holiday_type' => 'regular']),
        // A regular holiday not worked: paid in the basic, nothing deducted.
        prCell('2026-12-25', 'holiday', ['holiday_type' => 'regular']),
        // An ordinary day with 2 h approved overtime of 3 h: 2 × 150 × 1.25; the hour not approved is not paid.
        prCell('2026-11-24', 'present', ['overtime_minutes' => 180, 'approved_overtime_minutes' => 120]),
        // 2 h night work: 2 × 150 × 10%.
        prCell('2026-11-25', 'present', ['night_minutes' => 120]),
    ], null, false);

    expect(prLines($draft))->toEqual([
        'basic' => 13050.0,
        'premium' => 2760.0,    // 1,560 rest day + 1,200 holiday
        'overtime' => 375.0,
        'night' => 30.0,
    ])
        ->and($draft->figures['regular_holidays'])->toBe(2)
        ->and($draft->figures['unapproved_overtime_minutes'])->toBe(60);
});

test('a daily-rated person is paid for the days worked, paid leave and regular holidays', function () {
    $calc = new PayrollCalculator(prRules());
    $employee = prEmployee(1000, 'daily');
    $draft = $calc->start($employee);

    $calc->salary($draft, $employee, [
        prCell('2026-11-16', 'present'),
        prCell('2026-11-17', 'present'),
        prCell('2026-11-18', 'absent'),
        prCell('2026-11-19', 'on_leave', ['leave' => ['paid' => true, 'half_day' => false]]),
        prCell('2026-11-20', 'on_leave', ['leave' => ['paid' => false, 'half_day' => false]]),
        prCell('2026-11-30', 'holiday', ['holiday_type' => 'regular']),
        prCell('2026-11-21', 'half_day', ['worked_minutes' => 240, 'regular_minutes' => 240]),
    ], null, false);

    // 2 worked + 1 paid leave + 1 holiday + ½ = 4.5 days × ₱1,000.
    expect(prLines($draft))->toEqual(['basic' => 4500.0])
        ->and($draft->monthlyRate)->toBe(21750.0);   // 1,000 × 261 ÷ 12, for contributions
});

test('someone hired mid-period is not paid for the working days before they started', function () {
    $calc = new PayrollCalculator(prRules());
    $employee = prEmployee(26100, 'monthly', '2026-11-18');
    $draft = $calc->start($employee);

    $calc->salary($draft, $employee, [
        prCell('2026-11-16', null),
        prCell('2026-11-17', null),
        prCell('2026-11-18', 'present'),
    ], null, false);

    expect(prLines($draft))->toEqual(['basic' => 13050.0, 'not_employed' => -2400.0]);
});

test('absences never take basic pay below zero', function () {
    $calc = new PayrollCalculator(prRules());
    $employee = prEmployee();
    $draft = $calc->start($employee);

    $cells = array_map(fn (int $d) => prCell(sprintf('2026-11-%02d', $d), 'absent'), range(16, 30));
    $calc->salary($draft, $employee, $cells, null, false);

    expect($draft->gross())->toBe(0.0)
        ->and(array_column($draft->warnings, 'code'))->toContain('basic_floor');
});

test('contributions are taken by the share of the month; what the pay cannot cover is flagged, not made negative', function () {
    $calc = new PayrollCalculator(prRules());
    $employee = new Employee(['basic_salary' => 30000, 'pay_basis' => 'monthly', 'date_hired' => '2020-01-01']);
    $draft = $calc->start($employee);
    $calc->salary($draft, $employee, [prCell('2026-11-16', 'present')], null, false);
    $calc->contributions($draft, 0.5, ['sss_no' => '1', 'philhealth_no' => '2', 'pagibig_no' => '3']);
    $calc->tax($draft);

    // 15,000 basic; SSS 750, PhilHealth 375, Pag-IBIG 100; taxable 13,775 → ₱503.75.
    expect(prLines($draft))->toMatchArray(['sss' => 750.0, 'philhealth' => 375.0, 'pagibig' => 100.0, 'tax' => 503.75])
        ->and($draft->employerCost)->toBe(Money::sum([1500, 15, 375, 100]))
        ->and($draft->net())->toBe(13271.25);

    $broke = $calc->start($employee);
    $broke->add('earning', 'basic', 'Basic pay', 500, 10, taxable: true);
    $calc->contributions($broke, 0.5, []);

    expect($broke->net())->toBe(0.0)
        ->and(prLines($broke))->toMatchArray(['sss' => 500.0])
        ->and(collect($broke->warnings)->where('code', 'short'))->toHaveCount(3)
        ->and(collect($broke->warnings)->where('code', 'missing_ids'))->toHaveCount(1);
});

test('the 13th month is a twelfth of the basic earned, tax-free up to what is left of the ceiling', function () {
    $calc = new PayrollCalculator(prRules());
    $draft = $calc->start(prEmployee());

    $amount = $calc->thirteenthMonth($draft, 120000, 2000, 5000, false);

    // 120,000 ÷ 12 − 2,000 already paid = 8,000: 5,000 free, 3,000 taxable.
    expect($amount)->toBe(8000.0)
        ->and(array_column($draft->lines, 'amount'))->toBe([5000.0, 3000.0])
        ->and(array_column($draft->lines, 'is_taxable'))->toBe([false, true]);
});

test('final pay settles the year: tax on the year less what was withheld, refunded if over', function () {
    $calc = new PayrollCalculator(prRules());
    $owing = $calc->start(prEmployee());
    $owing->add('earning', 'basic', 'Basic pay', 100000, 10, taxable: true);
    $calc->tax($owing, ['taxable' => 400000, 'withheld' => 20000]);

    // Year: 500,000 → ₱42,500 due; ₱20,000 withheld → ₱22,500 more.
    expect(prLines($owing))->toMatchArray(['tax' => 22500.0])
        ->and($owing->figures['annualised_tax'])->toBe(['taxable' => 500000.0, 'tax' => 42500.0, 'withheld' => 20000.0]);

    $over = $calc->start(prEmployee());
    $over->add('earning', 'basic', 'Basic pay', 10000, 10, taxable: true);
    $calc->tax($over, ['taxable' => 200000, 'withheld' => 9000]);

    // Year: 210,000 is under ₱250,000 → nothing due; the ₱9,000 comes back.
    expect(prLines($over))->toMatchArray(['tax_refund' => 9000.0])
        ->and($over->net())->toBe(19000.0);
});

test('loans are taken as far as the pay goes, settled in full on final pay', function () {
    $calc = new PayrollCalculator(prRules());
    $loan = new EmployeeLoan(['type' => 'company', 'principal' => 10000, 'amortization' => 1500]);
    $loan->id = 7;

    $draft = $calc->start(prEmployee());
    $draft->add('earning', 'basic', 'Basic pay', 1000, 10, taxable: true);
    $calc->loans($draft, [['loan' => $loan, 'balance' => 6000.0]]);

    expect(prLines($draft))->toMatchArray(['loan' => 1000.0])
        ->and($draft->net())->toBe(0.0)
        ->and(array_column($draft->warnings, 'code'))->toBe(['short']);

    $final = $calc->start(prEmployee());
    $final->add('earning', 'basic', 'Basic pay', 50000, 10, taxable: true);
    $calc->loans($final, [['loan' => $loan, 'balance' => 6000.0]], settle: true);

    expect(prLines($final))->toMatchArray(['loan' => 6000.0]);
});

test('money rounds half up and prints with a true minus sign', function () {
    expect(Money::round(0.125))->toBe(0.13)
        ->and(Money::round(-0.0))->toBe(0.0)
        ->and(Money::sum([0.1, 0.2]))->toBe(0.3)
        ->and(Money::format(-1234.5))->toBe('−₱1,234.50');
});
