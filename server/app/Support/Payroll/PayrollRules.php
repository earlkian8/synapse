<?php

namespace App\Support\Payroll;

use App\Models\PayrollRun;
use App\Models\PayrollSetting;

/**
 * Everything a payroll is worked out under (ADR 0118), as one value: the pay
 * schedule, the factors a rate is converted by, the premium rates, and the
 * contribution and tax tables. Built from a company's {@see PayrollSetting}
 * over {@see defaults()}, and frozen into each {@see PayrollRun} so a payslip
 * can always be explained by the rules it was made under.
 *
 * The defaults are the Philippine rules in force for 2025 and 2026:
 *
 *  - **SSS** (Circular 2024-006): 15% of the monthly salary credit — 5% from the
 *    employee, 10% from the employer — on credits of ₱5,000 to ₱35,000 in
 *    ₱500 steps, the part above ₱20,000 going to the Mandatory Provident Fund;
 *    and the employer's EC of ₱10, or ₱30 from a ₱15,000 credit.
 *  - **PhilHealth** (2024 onward): 5% of the basic salary between ₱10,000 and
 *    ₱100,000, shared equally.
 *  - **Pag-IBIG** (2024 onward): 2% each on up to ₱10,000 of monthly
 *    compensation; 1% from an employee earning ₱1,500 or less.
 *  - **Withholding tax** (TRAIN, from 2023): the annual graduated table,
 *    applied to the period's taxable pay annualised by the runs in a year.
 *  - **Premiums** (Labor Code Arts. 87, 93, 94; DOLE's holiday pay rules):
 *    overtime 125%, or 130% of the day's rate on a rest day or holiday; rest
 *    day and special day 130%, both 150%; regular holiday 200%, on a rest day
 *    260%; night shift differential 10%.
 *  - **13th month pay**: tax-free up to ₱90,000 (RA 10963).
 *  - **Leave paid out at final pay**: vacation and service incentive leave
 *    (Labor Code Art. 95); a company adds others, such as sick leave, by code.
 */
final readonly class PayrollRules
{
    /** @var array<string, int> How many runs a year each schedule has. */
    public const FREQUENCIES = ['weekly' => 52, 'semi_monthly' => 24, 'monthly' => 12];

    /** @var array<string, string> */
    public const FREQUENCY_LABELS = ['weekly' => 'Weekly', 'semi_monthly' => 'Twice a month', 'monthly' => 'Monthly'];

    /** @var list<string> `split`: a share each run; `last`: all of it on the month's last run. */
    public const CONTRIBUTION_TIMINGS = ['split', 'last'];

    /** @var list<int> The usual factors: 5- and 6-day weeks, and every day. */
    public const DAYS_PER_YEAR = [261, 262, 313, 314, 365];

    /**
     * The premium rates, as a multiple of the hourly rate.
     *
     * @var array<string, float>
     */
    public const PREMIUMS = [
        'overtime' => 1.25,
        'overtime_special' => 1.30,
        'rest_day' => 1.30,
        'special_day' => 1.30,
        'special_rest_day' => 1.50,
        'regular_holiday' => 2.00,
        'regular_holiday_rest_day' => 2.60,
        'night_differential' => 0.10,
    ];

    /**
     * @var array{sss: array<string, float>, philhealth: array<string, float>, pagibig: array<string, float>}
     */
    public const STATUTORY = [
        'sss' => [
            'employee_rate' => 0.05,
            'employer_rate' => 0.10,
            'min_credit' => 5000,
            'max_credit' => 35000,
            'credit_step' => 500,
            'mpf_above' => 20000,
            'ec_low' => 10,
            'ec_high' => 30,
            'ec_high_from' => 15000,
        ],
        'philhealth' => [
            'rate' => 0.05,
            'floor' => 10000,
            'ceiling' => 100000,
        ],
        'pagibig' => [
            'employee_rate' => 0.02,
            'employee_rate_low' => 0.01,
            'low_up_to' => 1500,
            'employer_rate' => 0.02,
            'max_compensation' => 10000,
        ],
    ];

    /**
     * The annual graduated table: tax = base + rate × (income − over), on the
     * highest bracket the income is over.
     *
     * @var list<array{over: float, base: float, rate: float}>
     */
    public const TAX_TABLE = [
        ['over' => 0, 'base' => 0, 'rate' => 0],
        ['over' => 250000, 'base' => 0, 'rate' => 0.15],
        ['over' => 400000, 'base' => 22500, 'rate' => 0.20],
        ['over' => 800000, 'base' => 102500, 'rate' => 0.25],
        ['over' => 2000000, 'base' => 402500, 'rate' => 0.30],
        ['over' => 8000000, 'base' => 2202500, 'rate' => 0.35],
    ];

    /** @var list<string> The leave paid out at final pay, by code. */
    public const CONVERTIBLE_LEAVE = ['VL', 'SIL'];

    /**
     * @param  array<string, float>  $premiums
     * @param  array{sss: array<string, float>, philhealth: array<string, float>, pagibig: array<string, float>}  $statutory
     * @param  list<array{over: float, base: float, rate: float}>  $taxTable
     * @param  list<string>  $convertibleLeave  Leave type codes, upper case.
     */
    public function __construct(
        public string $frequency,
        public int $firstCutoffDay,
        public int $weekEndsOn,
        public int $payDayLag,
        public string $contributionTiming,
        public int $daysPerYear,
        public float $hoursPerDay,
        public array $premiums,
        public array $statutory,
        public array $taxTable,
        public float $thirteenthMonthExempt,
        public array $convertibleLeave,
    ) {}

    public static function defaults(): self
    {
        return self::fromArray([]);
    }

    public static function fromSetting(PayrollSetting $setting): self
    {
        return self::fromArray([
            'frequency' => $setting->pay_frequency,
            'first_cutoff_day' => $setting->first_cutoff_day,
            'week_ends_on' => $setting->week_ends_on,
            'pay_day_lag' => $setting->pay_day_lag,
            'contribution_timing' => $setting->contribution_timing,
            'days_per_year' => $setting->days_per_year,
            'hours_per_day' => $setting->hours_per_day,
            'premiums' => $setting->premiums ?? [],
            'statutory' => $setting->statutory ?? [],
            'tax_table' => $setting->tax_table ?? [],
            'thirteenth_month_exempt' => $setting->thirteenth_month_exempt,
            'convertible_leave' => $setting->convertible_leave,
        ]);
    }

    /**
     * Read a stored snapshot (or settings) back, every missing or unknown value
     * falling back to its default — so a snapshot from an older shape still
     * reads.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $frequency = array_key_exists((string) ($data['frequency'] ?? ''), self::FREQUENCIES) ? (string) $data['frequency'] : 'semi_monthly';
        $timing = in_array($data['contribution_timing'] ?? null, self::CONTRIBUTION_TIMINGS, true) ? (string) $data['contribution_timing'] : 'split';

        $premiums = [];
        foreach (self::PREMIUMS as $key => $default) {
            $value = $data['premiums'][$key] ?? null;
            $premiums[$key] = is_numeric($value) && (float) $value >= 0 ? (float) $value : $default;
        }

        $statutory = [];
        foreach (self::STATUTORY as $agency => $fields) {
            foreach ($fields as $key => $default) {
                $value = $data['statutory'][$agency][$key] ?? null;
                $statutory[$agency][$key] = is_numeric($value) && (float) $value >= 0 ? (float) $value : (float) $default;
            }
        }

        return new self(
            frequency: $frequency,
            firstCutoffDay: max(1, min(27, (int) ($data['first_cutoff_day'] ?? 15))),
            weekEndsOn: max(1, min(7, (int) ($data['week_ends_on'] ?? 7))),
            payDayLag: max(0, min(31, (int) ($data['pay_day_lag'] ?? 0))),
            contributionTiming: $timing,
            daysPerYear: max(200, min(366, (int) ($data['days_per_year'] ?? 261))),
            hoursPerDay: max(1.0, min(24.0, (float) ($data['hours_per_day'] ?? 8))),
            premiums: $premiums,
            statutory: $statutory,
            taxTable: self::normaliseTaxTable($data['tax_table'] ?? []),
            thirteenthMonthExempt: max(0.0, (float) ($data['thirteenth_month_exempt'] ?? 90000)),
            convertibleLeave: is_array($data['convertible_leave'] ?? null)
                ? array_values(array_unique(array_map(fn (mixed $code): string => mb_strtoupper(trim((string) $code)), array_filter($data['convertible_leave'], 'is_string'))))
                : self::CONVERTIBLE_LEAVE,
        );
    }

    /**
     * Brackets sorted by where they start, the first starting at zero; an
     * empty or unreadable table is the default one.
     *
     * @return list<array{over: float, base: float, rate: float}>
     */
    private static function normaliseTaxTable(mixed $table): array
    {
        $brackets = collect(is_array($table) ? $table : [])
            ->filter(fn (mixed $row): bool => is_array($row) && is_numeric($row['over'] ?? null) && is_numeric($row['base'] ?? null) && is_numeric($row['rate'] ?? null))
            ->map(fn (array $row): array => ['over' => max(0.0, (float) $row['over']), 'base' => max(0.0, (float) $row['base']), 'rate' => max(0.0, min(1.0, (float) $row['rate']))])
            ->sortBy('over')
            ->values();

        if ($brackets->isEmpty()) {
            return array_map(fn (array $row): array => ['over' => (float) $row['over'], 'base' => (float) $row['base'], 'rate' => (float) $row['rate']], self::TAX_TABLE);
        }

        if ($brackets->first()['over'] > 0) {
            $brackets->prepend(['over' => 0.0, 'base' => 0.0, 'rate' => 0.0]);
        }

        return $brackets->all();
    }

    /** Runs in a year, by the schedule. */
    public function periodsPerYear(): int
    {
        return self::FREQUENCIES[$this->frequency];
    }

    /** Runs in a month, by the schedule: what a monthly salary is divided by. */
    public function runsPerMonth(): float
    {
        return $this->periodsPerYear() / 12;
    }

    /**
     * The snapshot a run keeps.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'frequency' => $this->frequency,
            'first_cutoff_day' => $this->firstCutoffDay,
            'week_ends_on' => $this->weekEndsOn,
            'pay_day_lag' => $this->payDayLag,
            'contribution_timing' => $this->contributionTiming,
            'days_per_year' => $this->daysPerYear,
            'hours_per_day' => $this->hoursPerDay,
            'premiums' => $this->premiums,
            'statutory' => $this->statutory,
            'tax_table' => $this->taxTable,
            'thirteenth_month_exempt' => $this->thirteenthMonthExempt,
            'convertible_leave' => $this->convertibleLeave,
        ];
    }
}
