<?php

namespace App\Queries;

use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayItem;
use App\Models\LeaveType;
use App\Models\PayItemType;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\User;
use App\Support\OrganizationClock;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayrollPeriods;
use App\Support\Payroll\PayrollRoster;
use App\Support\Payroll\PayrollRules;
use App\Support\Payroll\PayslipPresenter;
use App\Support\Payroll\Remittances;
use App\Support\Payroll\TimeRecords;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What each screen of Payroll (ADR 0118) is shown, and to whom:
 *
 *  - HR (`payroll.view`): every run, every payslip whole with what HR should
 *    know about it, each person's pay items and loans, the remittances, and
 *    everybody's daily time records (ADR 0122);
 *  - the person (`payroll.view-own`): their own payslips, once released — the
 *    pay and the days behind it, never HR's working.
 */
class PayrollScreens
{
    /** The groups the runs list is split into. */
    public const VIEWS = [
        'open' => ['draft', 'approved'],
        'released' => ['released'],
        'void' => ['void'],
    ];

    public function __construct(
        private readonly PayrollRoster $roster,
        private readonly TimeRecords $timeRecords,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function runs(Request $request): array
    {
        $view = array_key_exists($request->string('view')->toString(), self::VIEWS) ? $request->string('view')->toString() : 'open';
        $search = $request->string('search')->toString();

        $runs = PayrollRun::query()
            ->whereIn('status', self::VIEWS[$view])
            ->search($search)
            ->latest('period_end')
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $year = (int) CarbonImmutable::parse(OrganizationClock::today())->format('Y');
        $released = PayrollRun::query()->where('status', 'released');
        $last = (clone $released)->where('kind', 'regular')->latest('period_end')->first();

        return [
            'runs' => [
                'data' => collect($runs->items())->map(fn (PayrollRun $run): array => $this->runSummary($run))->all(),
                'meta' => $this->meta($runs),
            ],
            'filters' => ['view' => $view, 'search' => $search],
            'counts' => collect(self::VIEWS)->map(fn (array $statuses): int => PayrollRun::query()->whereIn('status', $statuses)->count()),
            'stats' => [
                'drafts' => PayrollRun::query()->where('status', 'draft')->count(),
                'awaiting_release' => PayrollRun::query()->where('status', 'approved')->count(),
                'last_net' => $last ? (float) $last->net : null,
                'last_label' => $last?->periodLabel(),
                'year_gross' => Money::round((float) (clone $released)->whereYear('period_end', $year)->sum('gross')),
                'year' => $year,
            ],
            'generate' => $this->generateOptions(),
            'can' => $this->can($request->user()),
        ];
    }

    /**
     * One run: its figures, its register, what HR should look at — and, when one
     * is asked for, a payslip whole.
     *
     * @return array<string, mixed>
     */
    public function run(PayrollRun $run, Request $request): array
    {
        $run->load(['creator:id,first_name,middle_name,last_name,suffix', 'approver:id,first_name,middle_name,last_name,suffix', 'releaser:id,first_name,middle_name,last_name,suffix', 'voider:id,first_name,middle_name,last_name,suffix']);

        $payslips = $run->payslips()
            ->with('person:id,first_name,last_name,middle_name,suffix,photo')
            ->get()
            ->sortBy(fn (Payslip $p): string => mb_strtolower($p->name()))
            ->values();

        $selected = $request->filled('payslip')
            ? $payslips->first(fn (Payslip $p): bool => $p->hashid === $request->string('payslip')->toString())
            : null;

        $present = $payslips->pluck('employee_id')->all();

        return [
            'run' => [
                ...$this->runSummary($run),
                'options' => $run->options ?? [],
                'rules' => [
                    'frequency' => PayrollRules::FREQUENCY_LABELS[$run->payrollRules()->frequency],
                    'days_per_year' => $run->payrollRules()->daysPerYear,
                    'hours_per_day' => $run->payrollRules()->hoursPerDay,
                ],
                'notes' => $run->notes,
                'created_by' => $run->creator?->full_name,
                'created_at' => $run->created_at?->toIso8601String(),
                'computed_at' => $run->computed_at?->toIso8601String(),
                'approved_by' => $run->approver?->full_name,
                'approved_at' => $run->approved_at?->toIso8601String(),
                'released_by' => $run->releaser?->full_name,
                'released_at' => $run->released_at?->toIso8601String(),
                'voided_by' => $run->voider?->full_name,
                'voided_at' => $run->voided_at?->toIso8601String(),
                'void_reason' => $run->void_reason,
            ],
            'payslips' => $payslips->map(fn (Payslip $p): array => PayslipPresenter::row($p))->all(),
            'breakdown' => $this->breakdown($run),
            'warnings' => $this->warnings($payslips),
            'selected' => $selected ? PayslipPresenter::present($selected, forHr: true) : null,
            'addable' => $run->isDraft() && $run->kind !== 'final_pay'
                ? $this->roster->payable($run->period_start->toDateString(), $run->period_end->toDateString())
                    ->whereNotIn('id', $present)
                    ->with('department:id,name')
                    ->orderBy('last_name')->orderBy('first_name')
                    ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'employee_no', 'department_id'])
                    ->map(fn (Employee $e): array => ['id' => $e->id, 'name' => $e->full_name, 'employee_no' => $e->employee_no, 'department' => $e->department?->name])
                    ->all()
                : [],
            'can' => $this->can($request->user()),
        ];
    }

    /**
     * People and what they are paid every run: pay basis and rate, standing
     * items, loans — and, when one is asked for, their items and loans whole.
     *
     * @return array<string, mixed>
     */
    public function people(Request $request): array
    {
        $search = $request->string('search')->toString();
        $department = $request->integer('department') ?: null;
        $today = OrganizationClock::today();

        $people = $this->roster->employedBetween($today, $today)
            ->with('department:id,name', 'position:id,title')
            ->withCount(['payItems as items_count', 'loans as loans_count' => fn (Builder $q) => $q->where('status', 'active')])
            ->when($department, fn (Builder $q) => $q->where('department_id', $department))
            ->search($search)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $selected = $request->filled('employee')
            ? Employee::query()->with(['department:id,name', 'position:id,title'])->find($request->integer('employee'))
            : null;

        $everyone = $this->roster->employedBetween($today, $today);

        return [
            'people' => [
                'data' => collect($people->items())->map(fn (Employee $e): array => [
                    'id' => $e->id,
                    'name' => $e->full_name,
                    'initials' => $e->initials(),
                    'photo' => $e->photo_url,
                    'employee_no' => $e->employee_no,
                    'department' => $e->department?->name,
                    'position' => $e->position?->title,
                    'pay_basis' => $e->pay_basis ?? 'monthly',
                    'rate' => $e->basic_salary === null ? null : (float) $e->basic_salary,
                    'items_count' => (int) $e->items_count,
                    'loans_count' => (int) $e->loans_count,
                    'has_bank' => filled($e->bank_account_no),
                    'has_ids' => filled($e->sss_no) && filled($e->philhealth_no) && filled($e->pagibig_no) && filled($e->tin),
                ])->all(),
                'meta' => $this->meta($people),
            ],
            'filters' => ['search' => $search, 'department' => $department],
            'stats' => [
                'people' => (clone $everyone)->count(),
                'no_salary' => (clone $everyone)->where(fn (Builder $q) => $q->whereNull('basic_salary')->orWhere('basic_salary', '<=', 0))->count(),
                'no_bank' => (clone $everyone)->where(fn (Builder $q) => $q->whereNull('bank_account_no')->orWhere('bank_account_no', ''))->count(),
                'active_loans' => EmployeeLoan::query()->active()->count(),
            ],
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'selected' => $selected ? $this->payProfile($selected) : null,
            'types' => PayItemType::query()->active()->orderBy('kind')->orderBy('name')->get(['id', 'name', 'code', 'kind', 'is_taxable']),
            'loan_types' => collect(EmployeeLoan::TYPES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'can' => $this->can($request->user()),
        ];
    }

    /**
     * One person's standing pay items and loans, with each loan's balance.
     *
     * @return array<string, mixed>
     */
    public function payProfile(Employee $employee): array
    {
        $loans = $employee->loans()->latest('starts_on')->latest('id')->get();
        $repaid = EmployeeLoan::repaid($loans->pluck('id')->all());

        return [
            'id' => $employee->id,
            'name' => $employee->full_name,
            'initials' => $employee->initials(),
            'photo' => $employee->photo_url,
            'employee_no' => $employee->employee_no,
            'department' => $employee->department?->name,
            'position' => $employee->position?->title,
            'pay_basis' => $employee->pay_basis ?? 'monthly',
            'rate' => $employee->basic_salary === null ? null : (float) $employee->basic_salary,
            'items' => $employee->payItems()->with('type')->orderBy('id')->get()->map(fn (EmployeePayItem $item): array => [
                'id' => $item->id,
                'pay_item_type_id' => $item->pay_item_type_id,
                'name' => $item->type?->name,
                'kind' => $item->type?->kind,
                'is_taxable' => (bool) $item->type?->taxable(),
                'amount' => (float) $item->amount,
                'starts_on' => $item->starts_on?->toDateString(),
                'ends_on' => $item->ends_on?->toDateString(),
                'note' => $item->note,
            ])->all(),
            'loans' => $loans->map(fn (EmployeeLoan $loan): array => [
                'id' => $loan->id,
                'type' => $loan->type,
                'label' => $loan->label(),
                'reference_no' => $loan->reference_no,
                'principal' => (float) $loan->principal,
                'amortization' => (float) $loan->amortization,
                'repaid' => $repaid[$loan->id] ?? 0.0,
                'balance' => $loan->balance($repaid[$loan->id] ?? 0.0),
                'starts_on' => $loan->starts_on->toDateString(),
                'status' => $loan->status,
                'note' => $loan->note,
                'has_payments' => ($repaid[$loan->id] ?? 0) > 0 || $loan->lines()->exists(),
            ])->all(),
        ];
    }

    /**
     * The government's share for a month, and the tax withheld.
     *
     * @return array<string, mixed>
     */
    public function remittances(Request $request, Remittances $remittances): array
    {
        $month = $this->month($request->string('month')->toString());
        $data = $remittances->forMonth($month);

        $months = PayrollRun::query()->where('status', 'released')
            ->orderByDesc('period_end')
            ->pluck('period_end')
            ->map(fn ($date): string => CarbonImmutable::parse($date)->format('Y-m'))
            ->unique()
            ->values()
            ->take(24);

        return [
            'month' => $month->format('Y-m'),
            'month_label' => $month->format('F Y'),
            'months' => $months->map(fn (string $m): array => ['value' => $m, 'label' => CarbonImmutable::parse("{$m}-01")->format('F Y')])->all(),
            'remittances' => $data,
            'can' => $this->can($request->user()),
        ];
    }

    /**
     * Daily time records for a period (ADR 0122): a row per person with the
     * period's sums, and — when one is asked for — that person's every day.
     * Dates that are missing, the wrong way round or longer than a pay period
     * fall back to the pay schedule's current period.
     *
     * @return array<string, mixed>
     */
    public function timeRecords(Request $request): array
    {
        $rules = PayrollSetting::rules();
        $periods = new PayrollPeriods($rules);
        $today = CarbonImmutable::parse(OrganizationClock::today());
        [$from, $to] = $this->timeRecordPeriod($request, $periods, $today);
        $search = $request->string('search')->toString();
        $department = $request->integer('department') ?: null;

        $people = $this->timeRecords->people($from, $to, $department, $search)
            ->paginate($this->perPage($request))
            ->withQueryString();

        $cards = $this->timeRecords->for(collect($people->items()), $from, $to);

        $selected = $request->filled('employee')
            ? Employee::query()->find($request->integer('employee'))
            : null;

        // What wants a look across everybody in view, from the saved days
        // alone: lateness, missing clock-outs and overtime are only ever on one.
        $ids = $this->timeRecords->people($from, $to, $department, $search)->reorder()->select('employees.id');
        $days = AttendanceRecord::query()
            ->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$from, $to]);

        [$curStart, $curEnd] = $periods->containing($today);
        [$prevStart, $prevEnd] = $periods->before($today);
        $month = $today->startOfMonth();
        $lastMonth = $month->subMonth();

        return [
            'period' => ['from' => $from, 'to' => $to, 'label' => TimeRecords::periodLabel($from, $to)],
            'presets' => [
                ['key' => 'current', 'label' => 'This pay period', 'from' => $curStart->toDateString(), 'to' => $curEnd->toDateString()],
                ['key' => 'previous', 'label' => 'Last pay period', 'from' => $prevStart->toDateString(), 'to' => $prevEnd->toDateString()],
                ['key' => 'month', 'label' => $month->format('F'), 'from' => $month->toDateString(), 'to' => $month->endOfMonth()->toDateString()],
                ['key' => 'last_month', 'label' => $lastMonth->format('F'), 'from' => $lastMonth->toDateString(), 'to' => $lastMonth->endOfMonth()->toDateString()],
            ],
            'people' => [
                'data' => array_map(fn (array $card): array => [
                    'employee' => $card['employee'],
                    'schedule' => $card['schedule'],
                    'totals' => $card['totals'],
                    // The period at a glance: a status per day for the row's strip.
                    'statuses' => array_map(fn (array $day): ?string => $day['is_future'] ? null : $day['status'], $card['days']),
                ], $cards),
                'meta' => $this->meta($people),
            ],
            'stats' => [
                'people' => $people->total(),
                'late' => (clone $days)->where('late_minutes', '>', 0)->count(),
                // Today's open days are still going, not missed clock-outs.
                'incomplete' => (clone $days)->where('status', 'incomplete')
                    ->where('work_date', '<', $today->toDateString())->count(),
                'unapproved_overtime_minutes' => (int) (clone $days)
                    ->whereColumn('overtime_minutes', '>', 'approved_overtime_minutes')
                    ->sum(DB::raw('overtime_minutes - approved_overtime_minutes')),
            ],
            'filters' => ['search' => $search, 'department' => $department],
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'selected' => $selected ? $this->timeRecords->forEmployee($selected, $from, $to) : null,
            'max_days' => TimeRecords::MAX_DAYS,
            'max_people' => TimeRecords::MAX_PEOPLE_PER_FILE,
            'can' => $this->can($request->user()),
        ];
    }

    /**
     * Somebody's own released payslips, newest first.
     *
     * @return array<string, mixed>
     */
    public function mine(User $user): array
    {
        $employee = $user->employee;

        $payslips = $employee === null ? collect() : Payslip::query()
            ->with('run')
            ->where('employee_id', $employee->id)
            ->released()
            ->get()
            ->sortByDesc(fn (Payslip $p): string => $p->run->pay_date->toDateString().str_pad((string) $p->id, 10, '0', STR_PAD_LEFT))
            ->values();

        $year = (int) CarbonImmutable::parse(OrganizationClock::today())->format('Y');
        $thisYear = $payslips->filter(fn (Payslip $p): bool => (int) $p->run->pay_date->format('Y') === $year);

        return [
            'payslips' => $payslips->map(fn (Payslip $p): array => [
                'hashid' => $p->hashid,
                'run' => PayslipPresenter::run($p->run),
                'gross' => (float) $p->gross,
                'deductions' => (float) $p->deductions,
                'net' => (float) $p->net,
                'viewed' => $p->viewed_at !== null,
            ])->all(),
            'year' => [
                'year' => $year,
                'gross' => Money::sum($thisYear->pluck('gross')),
                'net' => Money::sum($thisYear->pluck('net')),
                'tax' => Money::sum($thisYear->map(fn (Payslip $p): float => (float) $p->lines()->where('category', 'tax')->sum('amount'))),
            ],
            'has_record' => $employee !== null,
        ];
    }

    /**
     * The settings screen: the company's rules as they stand, the defaults to
     * reset to, and the kinds of pay item.
     *
     * @return array<string, mixed>
     */
    public function settings(Request $request): array
    {
        $rules = PayrollSetting::rules();
        $periods = new PayrollPeriods($rules);
        $today = CarbonImmutable::parse(OrganizationClock::today());
        [$start, $end] = $periods->containing($today);

        return [
            'settings' => $rules->toArray(),
            'defaults' => PayrollRules::defaults()->toArray(),
            'saved' => PayrollSetting::query()->exists(),
            'current_period' => ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'pay_date' => $periods->payDate($end)->toDateString()],
            'types' => PayItemType::query()->withCount('assignments')->orderBy('kind')->orderBy('name')->get()->map(fn (PayItemType $type): array => [
                'id' => $type->id,
                'hashid' => $type->hashid,
                'name' => $type->name,
                'code' => $type->code,
                'kind' => $type->kind,
                'is_taxable' => $type->is_taxable,
                'description' => $type->description,
                'is_active' => $type->is_active,
                'people' => (int) $type->assignments_count,
            ])->all(),
            // The paid leave that could be converted to cash at final pay.
            'leave_types' => LeaveType::query()->where('is_paid', true)->orderBy('name')->get(['code', 'name', 'is_active'])
                ->filter(fn (LeaveType $type): bool => filled($type->code))
                ->map(fn (LeaveType $type): array => ['code' => mb_strtoupper($type->code), 'name' => $type->name, 'is_active' => (bool) $type->is_active])
                ->values()
                ->all(),
            'can' => ['manage' => $request->user()->can('setup.payroll.manage')],
        ];
    }

    // ── Pieces ───────────────────────────────────────────────────────────────

    /**
     * What the Generate dialog starts from: the period to suggest, who could be
     * paid, and who is leaving.
     *
     * @return array<string, mixed>
     */
    private function generateOptions(): array
    {
        $rules = PayrollSetting::rules();
        $periods = new PayrollPeriods($rules);
        $today = CarbonImmutable::parse(OrganizationClock::today());
        [$curStart, $curEnd] = $periods->containing($today);
        [$prevStart, $prevEnd] = $periods->before($today);

        $people = $this->roster->employedBetween($prevStart->toDateString(), $curEnd->toDateString())
            ->with('department:id,name')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'employee_no', 'department_id', 'basic_salary', 'pay_basis', 'photo']);

        return [
            'frequency' => $rules->frequency,
            'frequency_label' => PayrollRules::FREQUENCY_LABELS[$rules->frequency],
            'periods' => [
                ['key' => 'current', 'label' => 'This period', 'start' => $curStart->toDateString(), 'end' => $curEnd->toDateString(), 'pay_date' => $periods->payDate($curEnd)->toDateString(), 'contribution_share' => $periods->contributionShare($curEnd)],
                ['key' => 'previous', 'label' => 'Last period', 'start' => $prevStart->toDateString(), 'end' => $prevEnd->toDateString(), 'pay_date' => $periods->payDate($prevEnd)->toDateString(), 'contribution_share' => $periods->contributionShare($prevEnd)],
            ],
            'thirteenth' => [
                'start' => $today->startOfYear()->toDateString(),
                'end' => $today->endOfYear()->toDateString(),
                'pay_date' => $today->setDate((int) $today->format('Y'), 12, 15)->toDateString(),
            ],
            'people' => $people->map(fn (Employee $e): array => [
                'id' => $e->id,
                'name' => $e->full_name,
                'initials' => $e->initials(),
                'photo' => $e->photo_url,
                'employee_no' => $e->employee_no,
                'department_id' => $e->department_id,
                'department' => $e->department?->name,
                'has_salary' => (float) $e->basic_salary > 0,
                'pay_basis' => $e->pay_basis ?? 'monthly',
            ])->all(),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'leavers' => collect($this->roster->leavers())->map(fn (array $row): array => [
                'id' => $row['employee']->id,
                'name' => $row['employee']->full_name,
                'initials' => $row['employee']->initials(),
                'photo' => $row['employee']->photo_url,
                'employee_no' => $row['employee']->employee_no,
                'department' => $row['employee']->department?->name,
                'last_working_day' => $row['period_end'],
                'period_start' => $row['period_start'],
                'exit_type' => $row['case']->type,
                'has_salary' => (float) $row['employee']->basic_salary > 0,
                'has_final_pay' => PayrollRun::query()->where('kind', 'final_pay')->where('status', '!=', 'void')->whereHas('payslips', fn (Builder $q) => $q->where('employee_id', $row['employee']->id))->exists(),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function runSummary(PayrollRun $run): array
    {
        return [
            ...PayslipPresenter::run($run),
            'employee_count' => $run->employee_count,
            'gross' => (float) $run->gross,
            'deductions' => (float) $run->deductions,
            'net' => (float) $run->net,
            'employer_cost' => (float) $run->employer_cost,
        ];
    }

    /**
     * Where the money goes: earnings by category, and deductions by category —
     * for the run's composition bar.
     *
     * @return array{earnings: list<array{category: string, amount: float}>, deductions: list<array{category: string, amount: float}>}
     */
    private function breakdown(PayrollRun $run): array
    {
        $rows = PayslipLine::query()
            ->whereIn('payslip_id', $run->payslips()->select('id'))
            ->groupBy('kind', 'category')
            ->select('kind', 'category', DB::raw('sum(amount) as total'))
            ->get();

        $of = fn (string $kind): array => $rows->where('kind', $kind)
            ->map(fn ($row): array => ['category' => $row->category, 'amount' => Money::round((float) $row->total)])
            ->sortByDesc('amount')
            ->values()
            ->all();

        return ['earnings' => $of('earning'), 'deductions' => $of('deduction')];
    }

    /**
     * The run's warnings grouped by what they are about, with who.
     *
     * @param  Collection<int, Payslip>  $payslips
     * @return list<array{code: string, count: int, people: list<array{hashid: string, name: string, message: string}>}>
     */
    private function warnings($payslips): array
    {
        $groups = [];

        foreach ($payslips as $payslip) {
            foreach ($payslip->warnings ?? [] as $warning) {
                $groups[$warning['code']][] = ['hashid' => $payslip->hashid, 'name' => $payslip->name(), 'message' => $warning['message']];
            }
        }

        $order = ['negative_net', 'short', 'unapproved_overtime', 'incomplete', 'future_days', 'basic_floor', 'estimated', 'missing_bank', 'missing_ids'];

        return collect($groups)
            ->map(fn (array $people, string $code): array => ['code' => $code, 'count' => count($people), 'people' => $people])
            ->sortBy(fn (array $group): int => ($i = array_search($group['code'], $order, true)) === false ? 99 : $i)
            ->values()
            ->all();
    }

    /**
     * @return array<string, bool>
     */
    private function can(User $user): array
    {
        return [
            'view' => $user->can('payroll.view'),
            'manage' => $user->can('payroll.manage'),
            'approve' => $user->can('payroll.approve'),
            'settings' => $user->can('setup.payroll.view'),
            'edit_employees' => $user->can('employees.update'),
        ];
    }

    /**
     * The dates asked for, when they make a period a DTR can cover; otherwise
     * the pay schedule's current period.
     *
     * @return array{0: string, 1: string}
     */
    private function timeRecordPeriod(Request $request, PayrollPeriods $periods, CarbonImmutable $today): array
    {
        // A real calendar date, never one rolled over ("2026-02-31").
        $date = function (string $key) use ($request): ?CarbonImmutable {
            $value = $request->string($key)->toString();
            $parsed = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;

            return $parsed instanceof CarbonImmutable && $parsed->format('Y-m-d') === $value ? $parsed : null;
        };

        $from = $date('from');
        $to = $date('to');

        if ($from === null || $to === null || $to->lt($from) || $from->diffInDays($to) + 1 > TimeRecords::MAX_DAYS) {
            [$from, $to] = $periods->containing($today);
        }

        return [$from->toDateString(), $to->toDateString()];
    }

    private function month(string $value): CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}$/', $value) === 1) {
            return CarbonImmutable::parse("{$value}-01");
        }

        $last = PayrollRun::query()->where('status', 'released')->max('period_end');

        return CarbonImmutable::parse($last ?? OrganizationClock::today())->startOfMonth();
    }

    private function perPage(Request $request): int
    {
        return in_array($request->integer('per_page'), [10, 15, 25, 50, 100], true) ? $request->integer('per_page') : 25;
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array<string, int|null>
     */
    private function meta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }
}
