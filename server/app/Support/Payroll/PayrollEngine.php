<?php

namespace App\Support\Payroll;

use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayItem;
use App\Models\LeaveType;
use App\Models\OffboardingCase;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Queries\AttendanceRangeQuery;
use App\Queries\LeaveBalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Writes the payslips of a run (ADR 0118): gathers what each person's pay is
 * worked out from — their days, standing pay items, loans, earlier payslips and
 * the lines HR added — hands it to the {@see PayrollCalculator}, and stores the
 * result. Computing a payslip again replaces every line but those HR added by
 * hand. The run's totals are kept as the sum of its payslips.
 */
class PayrollEngine
{
    public function __construct(
        private readonly AttendanceRangeQuery $range,
        private readonly LeaveBalanceService $balances,
    ) {}

    /**
     * Work out (or work out again) the payslips of these people in a run.
     *
     * @param  Collection<int, Employee>  $employees
     * @return int How many payslips were written; a 13th month of nothing is not.
     */
    public function compute(PayrollRun $run, Collection $employees): int
    {
        $employees = $employees->filter(fn (Employee $e): bool => (float) $e->basic_salary > 0)->values();

        if ($employees->isEmpty()) {
            return 0;
        }

        $employees->loadMissing(['department:id,name', 'position:id,title']);
        $rules = $run->payrollRules();
        $calculator = new PayrollCalculator($rules);
        $options = $run->options ?? [];
        $ids = $employees->pluck('id')->all();
        $start = $run->period_start->toDateString();
        $end = $run->period_end->toDateString();

        $cells = $run->kind === 'thirteenth_month'
            ? collect()
            : $this->range->forEmployees($employees, $start, $end)->mapWithKeys(fn (array $row): array => [$row['employee']->id => $row['cells']]);

        $items = ($run->kind === 'regular' && ($options['pay_items'] ?? true))
            ? EmployeePayItem::query()->with('type')->whereIn('employee_id', $ids)->inForce($start, $end)->get()->groupBy('employee_id')
            : collect();

        $loans = $run->kind !== 'thirteenth_month' && ($options['loans'] ?? true)
            ? $this->loans($ids, $end, $run->id)
            : collect();

        $separations = OffboardingCase::query()
            ->whereIn('employee_id', $ids)
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('last_working_day')
            ->pluck('last_working_day', 'employee_id')
            ->map(fn ($date): CarbonImmutable => CarbonImmutable::parse($date));

        $existing = $run->payslips()->whereIn('employee_id', $ids)->with(['lines' => fn ($q) => $q->where('is_manual', true)])->get()->keyBy('employee_id');
        $year = (int) $run->period_end->format('Y');
        [$basicEarned, $thirteenthPaid, $paidFrom] = $run->kind === 'regular' ? [[], [], []] : $this->thirteenthBasis($ids, $run, $year);
        $yearToDate = $run->kind === 'final_pay' ? $this->yearToDate($ids, $run, $year) : [];

        $written = 0;

        foreach ($employees as $employee) {
            $draft = $calculator->start($employee);
            $person = $this->snapshot($employee);
            $manual = $existing->get($employee->id)?->lines->map(fn (PayslipLine $line): array => $line->only(['kind', 'category', 'label', 'quantity', 'unit', 'rate', 'amount', 'is_taxable', 'created_by']))->all() ?? [];
            $paidAlready = $thirteenthPaid[$employee->id] ?? 0.0;
            $exemptLeft = $rules->thirteenthMonthExempt - $paidAlready;

            if ($run->kind === 'thirteenth_month') {
                [$earned, $estimated] = isset($basicEarned[$employee->id])
                    ? [$basicEarned[$employee->id], false]
                    : [$this->estimatedBasic($employee, $run, $separations->get($employee->id)), true];

                $amount = $calculator->thirteenthMonth($draft, $earned, $paidAlready, $exemptLeft, $estimated);
                $this->warnPartialYear($draft, $employee, $run, $year, $paidFrom[$employee->id] ?? null);

                if ($amount <= 0 && $manual === [] && ! $existing->has($employee->id)) {
                    continue;
                }

                $calculator->manual($draft, $manual);
            } else {
                $final = $run->kind === 'final_pay';
                $calculator->salary($draft, $employee, $cells->get($employee->id, []), $separations->get($employee->id), byDays: $final);

                if ($final) {
                    $earnedNow = Money::sum(array_column(array_filter($draft->lines, fn (array $l): bool => in_array($l['category'], PayslipLine::BASIC, true)), 'amount'));
                    $calculator->thirteenthMonth($draft, ($basicEarned[$employee->id] ?? 0.0) + $earnedNow, $paidAlready, $exemptLeft, false);
                    $this->warnPartialYear($draft, $employee, $run, $year, $paidFrom[$employee->id] ?? $run->period_start->toDateString());

                    if ($options['leave_conversion'] ?? true) {
                        $calculator->leaveConversion($draft, $this->unusedLeave($employee, $year, $rules->convertibleLeave));
                    }
                }

                $calculator->itemEarnings($draft, $items->get($employee->id, []));
                $calculator->manual($draft, array_filter($manual, fn (array $l): bool => $l['kind'] === 'earning'));
                $calculator->contributions($draft, (float) ($options['contribution_share'] ?? 0), $person);
            }

            if ($options['withhold_tax'] ?? false) {
                $calculator->tax($draft, $run->kind === 'final_pay' ? ($yearToDate[$employee->id] ?? ['taxable' => 0.0, 'withheld' => 0.0]) : null);
            }

            if ($run->kind !== 'thirteenth_month') {
                $calculator->manual($draft, array_filter($manual, fn (array $l): bool => $l['kind'] === 'deduction'));
                $calculator->itemDeductions($draft, $items->get($employee->id, []));
                $calculator->loans($draft, $loans->get($employee->id, []), settle: $run->kind === 'final_pay');
            }

            $calculator->finish($draft, $person);
            $this->write($run, $employee, $draft, $person);
            $written++;
        }

        $this->total($run);

        return $written;
    }

    /**
     * Keep the run's figures the sum of its payslips.
     */
    public function total(PayrollRun $run): void
    {
        $totals = $run->payslips()
            ->selectRaw('count(*) as people, coalesce(sum(gross), 0) as gross, coalesce(sum(deductions), 0) as deductions, coalesce(sum(net), 0) as net, coalesce(sum(employer_cost), 0) as employer_cost')
            ->toBase()
            ->first();

        $run->forceFill([
            'employee_count' => (int) $totals->people,
            'gross' => Money::round((float) $totals->gross),
            'deductions' => Money::round((float) $totals->deductions),
            'net' => Money::round((float) $totals->net),
            'employer_cost' => Money::round((float) $totals->employer_cost),
        ])->save();
    }

    /**
     * Recompute one payslip's totals from its lines, after a line was added or
     * removed by hand — without working the pay out again.
     */
    public function retotal(Payslip $payslip): void
    {
        $lines = $payslip->lines()->get();
        $gross = Money::sum($lines->where('kind', 'earning')->pluck('amount'));
        $deductions = Money::sum($lines->where('kind', 'deduction')->pluck('amount'));

        $payslip->forceFill([
            'gross' => $gross,
            'deductions' => $deductions,
            'net' => Money::round($gross - $deductions),
        ])->save();
    }

    /**
     * Who the payslip is made out to, as the record says today.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Employee $employee): array
    {
        return [
            'name' => $employee->full_name,
            'employee_no' => $employee->employee_no,
            'department' => $employee->department?->name,
            'position' => $employee->position?->title,
            'employment_type' => $employee->employment_type,
            'tin' => $employee->tin,
            'sss_no' => $employee->sss_no,
            'philhealth_no' => $employee->philhealth_no,
            'pagibig_no' => $employee->pagibig_no,
            'bank_name' => $employee->bank_name,
            'bank_account_no' => $employee->bank_account_no,
        ];
    }

    /**
     * @param  array<string, mixed>  $person
     */
    private function write(PayrollRun $run, Employee $employee, PayslipDraft $draft, array $person): void
    {
        DB::transaction(function () use ($run, $employee, $draft, $person): void {
            $payslip = Payslip::query()->firstOrNew(['payroll_run_id' => $run->id, 'employee_id' => $employee->id]);
            $payslip->fill([
                'employee' => $person,
                'period_start' => $run->period_start,
                'period_end' => $run->period_end,
                'pay_basis' => $employee->pay_basis ?? 'monthly',
                'rate' => (float) $employee->basic_salary,
                'daily_rate' => $draft->dailyRate,
                'hourly_rate' => $draft->hourlyRate,
                'attendance' => $draft->figures,
                'contributions' => $draft->contributions,
                'gross' => $draft->gross(),
                'taxable' => $draft->taxable(),
                'deductions' => $draft->deductions(),
                'net' => $draft->net(),
                'employer_cost' => $draft->employerCost,
                'warnings' => $draft->warnings,
            ])->save();

            $payslip->lines()->delete();
            $now = now();

            PayslipLine::query()->insert(array_map(fn (array $line): array => [
                ...$line,
                'organization_id' => $run->organization_id,
                'payslip_id' => $payslip->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $draft->sorted()));
        });
    }

    /**
     * Each person's active loans with something left to repay, and what is left.
     *
     * @param  list<int>  $ids
     * @return Collection<int, list<array{loan: EmployeeLoan, balance: float}>>
     */
    private function loans(array $ids, string $end, int $runId): Collection
    {
        $loans = EmployeeLoan::query()->active()->whereIn('employee_id', $ids)->whereDate('starts_on', '<=', $end)->orderBy('starts_on')->orderBy('id')->get();
        $repaid = EmployeeLoan::repaid($loans->pluck('id')->all(), $runId);

        return $loans
            ->map(fn (EmployeeLoan $loan): array => ['loan' => $loan, 'balance' => $loan->balance($repaid[$loan->id] ?? 0.0)])
            ->filter(fn (array $row): bool => $row['balance'] > 0)
            ->groupBy(fn (array $row): int => $row['loan']->employee_id)
            ->map(fn (Collection $rows): array => $rows->values()->all());
    }

    /**
     * For a 13th month or a final pay: each person's basic pay in the year's
     * released regular and final-pay runs, and the 13th month already released
     * to them in it.
     *
     * @param  list<int>  $ids
     * @return array{0: array<int, float>, 1: array<int, float>, 2: array<int, string>}
     */
    private function thirteenthBasis(array $ids, PayrollRun $run, int $year): array
    {
        [$from, $to] = $run->kind === 'thirteenth_month'
            ? [$run->period_start->toDateString(), $run->period_end->toDateString()]
            : ["{$year}-01-01", "{$year}-12-31"];

        $sum = fn (array $categories, array $kinds) => DB::table('payslip_lines')
            ->join('payslips', 'payslips.id', '=', 'payslip_lines.payslip_id')
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->where('payroll_runs.organization_id', $run->organization_id)
            ->where('payroll_runs.status', 'released')
            ->where('payroll_runs.id', '!=', $run->id)
            ->whereIn('payroll_runs.kind', $kinds)
            ->whereIn('payslips.employee_id', $ids)
            ->whereIn('payslip_lines.category', $categories)
            ->whereBetween('payslips.period_end', [$from, $to])
            ->groupBy('payslips.employee_id')
            ->selectRaw('payslips.employee_id as employee_id, sum(payslip_lines.amount) as total')
            ->pluck('total', 'employee_id')
            ->map(fn ($total): float => Money::round((float) $total))
            ->all();

        $paidFrom = DB::table('payslips')
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->where('payroll_runs.organization_id', $run->organization_id)
            ->where('payroll_runs.status', 'released')
            ->whereIn('payroll_runs.kind', ['regular', 'final_pay'])
            ->whereIn('payslips.employee_id', $ids)
            ->whereBetween('payslips.period_end', [$from, $to])
            ->groupBy('payslips.employee_id')
            ->selectRaw('payslips.employee_id as employee_id, min(payslips.period_start) as first_start')
            ->pluck('first_start', 'employee_id')
            ->map(fn ($date): string => CarbonImmutable::parse($date)->toDateString())
            ->all();

        return [
            $sum(PayslipLine::BASIC, ['regular', 'final_pay']),
            $sum(['thirteenth_month'], ['thirteenth_month', 'final_pay']),
            $paidFrom,
        ];
    }

    /**
     * Each person's taxable pay and tax withheld so far in the year, from the
     * year's released runs — what final pay settles the year against.
     *
     * @param  list<int>  $ids
     * @return array<int, array{taxable: float, withheld: float}>
     */
    private function yearToDate(array $ids, PayrollRun $run, int $year): array
    {
        $base = fn () => DB::table('payslips')
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->where('payroll_runs.organization_id', $run->organization_id)
            ->where('payroll_runs.status', 'released')
            ->where('payroll_runs.id', '!=', $run->id)
            ->whereIn('payslips.employee_id', $ids)
            ->whereBetween('payslips.period_end', ["{$year}-01-01", "{$year}-12-31"])
            ->groupBy('payslips.employee_id');

        $taxable = $base()->selectRaw('payslips.employee_id as employee_id, sum(payslips.taxable) as total')->pluck('total', 'employee_id');
        $withheld = $base()
            ->join('payslip_lines', 'payslip_lines.payslip_id', '=', 'payslips.id')
            ->where('payslip_lines.category', 'tax')
            ->selectRaw('payslips.employee_id as employee_id, sum(payslip_lines.amount) as total')
            ->pluck('total', 'employee_id');

        return collect($ids)->mapWithKeys(fn (int $id): array => [$id => [
            'taxable' => Money::round((float) ($taxable[$id] ?? 0)),
            'withheld' => Money::round((float) ($withheld[$id] ?? 0)),
        ]])->all();
    }

    /**
     * A 13th month counts only the basic pay of released runs. When those start
     * well after the person (or the year) did, say so: the months before were
     * paid outside SYNAPSE and are not in it.
     */
    private function warnPartialYear(PayslipDraft $draft, Employee $employee, PayrollRun $run, int $year, ?string $paidFrom): void
    {
        if ($paidFrom === null) {
            return;
        }

        $from = $run->kind === 'thirteenth_month'
            ? CarbonImmutable::parse($run->period_start)
            : CarbonImmutable::create($year, 1, 1);

        if ($employee->date_hired !== null && $employee->date_hired->gt($from)) {
            $from = CarbonImmutable::parse($employee->date_hired);
        }

        if (CarbonImmutable::parse($paidFrom)->gt($from->addDays(31))) {
            $since = 'Released payroll for this person starts on '.CarbonImmutable::parse($paidFrom)->format('M j');

            $draft->warn('partial_year', $run->kind === 'final_pay'
                ? $since.', so the 13th month and the tax for the year count nothing paid or withheld before then. Add the earlier pay as adjustments, or check the tax line by hand.'
                : $since.', so basic pay before then is not counted. Add it as an adjustment if it should be.');
        }
    }

    /**
     * A year's basic pay worked out from the salary, for somebody with no
     * released payroll in it: the monthly rate for each day they were employed.
     */
    private function estimatedBasic(Employee $employee, PayrollRun $run, ?CarbonImmutable $separatedOn): float
    {
        $from = CarbonImmutable::parse($run->period_start);
        $to = CarbonImmutable::parse($run->period_end);

        if ($employee->date_hired !== null && $employee->date_hired->gt($from)) {
            $from = CarbonImmutable::parse($employee->date_hired);
        }

        if ($separatedOn !== null && $separatedOn->lt($to)) {
            $to = $separatedOn;
        }

        if ($to->lt($from)) {
            return 0.0;
        }

        $employed = (int) $from->diffInDays($to) + 1;
        $monthly = (new PayrollCalculator($run->payrollRules()))->start($employee)->monthlyRate;

        return Money::round($monthly * 12 * min($employed, $from->daysInYear) / $from->daysInYear);
    }

    /**
     * The leave a leaver has not used this year that the company pays out —
     * by the codes in the settings — by type.
     *
     * @param  list<string>  $codes
     * @return list<array{name: string, days: float}>
     */
    private function unusedLeave(Employee $employee, int $year, array $codes): array
    {
        $types = LeaveType::query()
            ->where('is_paid', true)
            ->get()
            ->filter(fn (LeaveType $type): bool => in_array(mb_strtoupper((string) $type->code), $codes, true))
            ->sortBy('name')
            ->values();
        $rows = $this->balances->forEmployees(collect([$employee]), $types, $year)[$employee->id] ?? [];

        return collect($rows)
            ->filter(fn (array $row): bool => $row['remaining'] > 0)
            ->map(fn (array $row): array => ['name' => $row['name'], 'days' => (float) $row['remaining']])
            ->values()
            ->all();
    }
}
