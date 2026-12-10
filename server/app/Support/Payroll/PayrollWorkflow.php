<?php

namespace App\Support\Payroll;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Every step of a payroll run (ADR 0118), and the rules that hold them:
 *
 *  - **Generate** pays everybody the dates can pay, or the people chosen, in
 *    one go — a draft. Nobody is paid twice for a day: somebody already paid
 *    for any of the dates in a run that was not voided is left out, and told
 *    about.
 *  - **A draft can change**: recomputed from attendance and the settings as
 *    they now stand, people added or taken out, lines added by hand.
 *  - **Approve** locks the figures. A run with a negative net pay, or nobody in
 *    it, cannot be approved. Approval can be taken back to make a change.
 *  - **Release** shows the payslips to their people, tells each of them, and
 *    marks the loans it finished paying.
 *  - **Void** withdraws an approved or released run, with a reason; its loan
 *    repayments are given back. Nothing approved is ever edited.
 *
 * Every step is written to the activity log — by reference and headcount, never
 * by amount, since the log is read by people who cannot see pay.
 */
class PayrollWorkflow
{
    public function __construct(
        private readonly PayrollEngine $engine,
        private readonly PayrollRoster $roster,
    ) {}

    /**
     * Generate a run: everybody payable, or the people chosen.
     *
     * @param  array{kind: string, period_start: string, period_end: string, pay_date: string, employee_ids?: ?list<int>, department_id?: ?int, contributions?: bool, withhold_tax?: bool, pay_items?: bool, loans?: bool, leave_conversion?: bool, notes?: ?string}  $input
     * @return array{run: PayrollRun, no_salary: int, already_paid: list<string>, nothing_due: int}
     *
     * @throws PayrollException
     */
    public function generate(array $input, User $by): array
    {
        $kind = $input['kind'];
        $start = CarbonImmutable::parse($input['period_start']);
        $end = CarbonImmutable::parse($input['period_end']);
        $rules = PayrollSetting::rules();
        $chosen = $input['employee_ids'] ?? null;

        if ($kind === 'final_pay' && count($chosen ?? []) !== 1) {
            throw new PayrollException('Final pay is for one person: choose who is leaving.');
        }

        $employees = $this->roster->employedBetween($start->toDateString(), $end->toDateString())
            ->when($chosen !== null, fn ($q) => $q->whereIn('id', $chosen))
            ->when($chosen === null && ! empty($input['department_id']), fn ($q) => $q->where('department_id', $input['department_id']))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $noSalary = $employees->filter(fn (Employee $e): bool => (float) $e->basic_salary <= 0)->count();
        $employees = $employees->filter(fn (Employee $e): bool => (float) $e->basic_salary > 0)->values();
        $alreadyPaid = collect();

        if ($kind !== 'thirteenth_month') {
            $paid = $this->roster->alreadyPaid($employees->pluck('id')->all(), $start->toDateString(), $end->toDateString());
            $alreadyPaid = $employees->filter(fn (Employee $e): bool => $paid->has($e->id))->map(fn (Employee $e): string => "{$e->full_name} ({$paid->get($e->id)})")->values();
            $employees = $employees->reject(fn (Employee $e): bool => $paid->has($e->id))->values();
        }

        if ($employees->isEmpty()) {
            throw new PayrollException(match (true) {
                $alreadyPaid->isNotEmpty() => 'Everybody chosen is already paid for these dates: '.$alreadyPaid->take(3)->implode(', ').($alreadyPaid->count() > 3 ? ', and others' : '').'. Void that run first to pay them again.',
                $noSalary > 0 => 'Nobody chosen has a salary on their record. Add one on the employee record first.',
                default => 'Nobody is employed on these dates.',
            });
        }

        $run = DB::transaction(function () use ($kind, $start, $end, $input, $rules, $by): PayrollRun {
            $run = new PayrollRun([
                'kind' => $kind,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'pay_date' => $input['pay_date'],
                'options' => $this->options($kind, $input, $rules, $end),
                'rules' => $rules->toArray(),
                'notes' => $input['notes'] ?? null,
                'created_by' => $by->id,
            ]);
            $run->reference = $this->nextReference($kind, (int) $end->format('Y'));
            $run->save();

            return $run;
        });

        $written = $this->engine->compute($run, $employees);
        $this->stamp($run, $by);

        if ($written === 0) {
            $run->delete();

            throw new PayrollException('Nobody chosen has any 13th month pay due: it was paid in full already, or there was no basic pay in the year.');
        }

        $this->log('created', "Generated {$run->reference}, {$run->kindLabel()} for {$run->periodLabel()}, for {$written} ".str('person')->plural($written), $run);

        return [
            'run' => $run->refresh(),
            'no_salary' => $noSalary,
            'already_paid' => $alreadyPaid->all(),
            'nothing_due' => $employees->count() - $written,
        ];
    }

    /**
     * Work a draft out again — from attendance, pay items, loans and the
     * settings as they stand now — keeping the lines HR added. Only the people
     * given, when some are.
     *
     * @param  list<int>|null  $employeeIds
     *
     * @throws PayrollException
     */
    public function recompute(PayrollRun $run, User $by, ?array $employeeIds = null): int
    {
        $this->assertDraft($run);

        $rules = PayrollSetting::rules();
        $options = $run->options ?? [];

        if (array_key_exists('contributions', $options)) {
            $options['contribution_share'] = $options['contributions'] ? (new PayrollPeriods($rules))->contributionShare(CarbonImmutable::parse($run->period_end)) : 0.0;
        }

        $run->forceFill(['rules' => $rules->toArray(), 'options' => $options])->save();

        $ids = $employeeIds ?? $run->payslips()->pluck('employee_id')->all();
        $employees = Employee::withTrashed()->whereIn('id', $ids)->get();

        // Somebody whose salary was taken off their record has nothing to be paid.
        $dropped = $employees->filter(fn (Employee $e): bool => (float) $e->basic_salary <= 0)->pluck('id')->all();
        if ($dropped !== []) {
            $run->payslips()->whereIn('employee_id', $dropped)->delete();
        }

        $written = $this->engine->compute($run, $employees);
        $this->engine->total($run);
        $this->stamp($run, $by);

        if ($employeeIds === null) {
            $this->log('updated', "Recomputed {$run->reference}", $run);
        }

        return $written;
    }

    /**
     * Add people to a draft.
     *
     * @param  list<int>  $employeeIds
     * @return array{added: int, already_paid: list<string>}
     *
     * @throws PayrollException
     */
    public function addPeople(PayrollRun $run, array $employeeIds, User $by): array
    {
        $this->assertDraft($run);

        if ($run->kind === 'final_pay') {
            throw new PayrollException('Final pay is for one person. Generate another final pay for somebody else.');
        }

        $start = $run->period_start->toDateString();
        $end = $run->period_end->toDateString();
        $present = $run->payslips()->pluck('employee_id')->all();

        $employees = $this->roster->payable($start, $end)
            ->whereIn('id', array_diff($employeeIds, $present))
            ->get();

        $paid = $run->kind === 'regular' ? $this->roster->alreadyPaid($employees->pluck('id')->all(), $start, $end, $run->id) : collect();
        $alreadyPaid = $employees->filter(fn (Employee $e): bool => $paid->has($e->id))->map(fn (Employee $e): string => "{$e->full_name} ({$paid->get($e->id)})")->values()->all();
        $employees = $employees->reject(fn (Employee $e): bool => $paid->has($e->id))->values();

        $added = $this->engine->compute($run, $employees);
        $this->stamp($run, $by);

        if ($added > 0) {
            $this->log('updated', "Added {$added} ".str('person')->plural($added)." to {$run->reference}", $run);
        }

        return ['added' => $added, 'already_paid' => $alreadyPaid];
    }

    /**
     * @throws PayrollException
     */
    public function removePayslip(Payslip $payslip): void
    {
        $run = $payslip->run;
        $this->assertDraft($run);

        if ($run->payslips()->count() === 1) {
            throw new PayrollException('This is the only payslip in the run. Delete the draft instead.');
        }

        $name = $payslip->name();
        $payslip->delete();
        $this->engine->total($run);

        $this->log('updated', "Took {$name} out of {$run->reference}", $run);
    }

    /**
     * A line added by hand to a draft payslip: a one-off earning or deduction.
     * The payslip is worked out again around it, since it can move the tax.
     *
     * @param  array{kind: string, label: string, amount: float|string, is_taxable?: bool}  $line
     *
     * @throws PayrollException
     */
    public function addAdjustment(Payslip $payslip, array $line, User $by): PayslipLine
    {
        $run = $payslip->run;
        $this->assertDraft($run);

        $created = $payslip->lines()->create([
            'kind' => $line['kind'],
            'category' => 'adjustment',
            'label' => $line['label'],
            'amount' => Money::round((float) $line['amount']),
            'is_taxable' => $line['kind'] === 'earning' && ($line['is_taxable'] ?? false),
            'is_manual' => true,
            'created_by' => $by->id,
            'sort' => $line['kind'] === 'earning' ? 60 : 115,
        ]);

        $this->recompute($run, $by, [$payslip->employee_id]);
        $this->log('updated', "Added \"{$created->label}\" to {$payslip->name()}'s payslip in {$run->reference}", $run);

        return $created;
    }

    /**
     * @throws PayrollException
     */
    public function removeAdjustment(PayslipLine $line, User $by): void
    {
        $payslip = $line->payslip;
        $run = $payslip->run;
        $this->assertDraft($run);

        if (! $line->is_manual) {
            throw new PayrollException('Only a line added by hand can be removed. The rest come from attendance, pay items and the settings: change those and recompute.');
        }

        $label = $line->label;
        $line->delete();
        $this->recompute($run, $by, [$payslip->employee_id]);

        $this->log('updated', "Removed \"{$label}\" from {$payslip->name()}'s payslip in {$run->reference}", $run);
    }

    /**
     * Lock the figures.
     *
     * @throws PayrollException
     */
    public function approve(PayrollRun $run, User $by): void
    {
        $this->assertDraft($run);

        if ($run->payslips()->count() === 0) {
            throw new PayrollException('There is nobody in this run to approve.');
        }

        $negative = $run->payslips()->where('net', '<', 0)->get();

        if ($negative->isNotEmpty()) {
            throw new PayrollException('Net pay is negative for '.$negative->map(fn (Payslip $p): string => $p->name())->take(3)->implode(', ').'. Change their adjustments before approving.');
        }

        $run->forceFill(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()])->save();

        $this->log('approved', "Approved {$run->reference}", $run);

        Notifier::toPermission(
            'payroll.approve',
            "Payroll approved: {$run->reference}",
            "{$run->kindLabel()} for {$run->periodLabel()}, {$run->employee_count} ".str('person')->plural($run->employee_count).'. Release it to show the payslips.',
            route('payroll.runs.show', $run),
            'info',
            'payroll',
            $by,
            except: [$by->id],
        );
    }

    /**
     * Take an approval back, to change something.
     *
     * @throws PayrollException
     */
    public function reopen(PayrollRun $run, User $by): void
    {
        if ($run->status !== 'approved') {
            throw new PayrollException($run->status === 'released'
                ? 'A released run cannot be changed. Void it and generate it again.'
                : 'Only an approved run can be taken back to a draft.');
        }

        $run->forceFill(['status' => 'draft', 'approved_by' => null, 'approved_at' => null])->save();

        $this->log('updated', "Took {$run->reference} back to a draft", $run);
    }

    /**
     * Show the payslips to their people.
     *
     * @throws PayrollException
     */
    public function release(PayrollRun $run, User $by): void
    {
        if ($run->status !== 'approved') {
            throw new PayrollException('Approve the run before releasing it.');
        }

        DB::transaction(function () use ($run, $by): void {
            $run->forceFill(['status' => 'released', 'released_by' => $by->id, 'released_at' => now()])->save();
            $this->settleLoans($run);
        });

        $this->log('updated', "Released {$run->reference}", $run);

        $run->payslips()->with('person.user')->get()->each(function (Payslip $payslip) use ($run, $by): void {
            $user = $payslip->person?->user;

            if ($user !== null) {
                Notifier::toUser($user, 'Your payslip is ready', "{$run->kindLabel()} for {$run->periodLabel()}, paid ".$run->pay_date->format('M j').'.', route('payroll.me.show', $payslip), 'success', 'payroll', $by);
            }
        });
    }

    /**
     * Withdraw an approved or released run. Its loan repayments are given back;
     * the people a released one was shown to are told.
     *
     * @throws PayrollException
     */
    public function void(PayrollRun $run, string $reason, User $by): void
    {
        if (! in_array($run->status, ['approved', 'released'], true)) {
            throw new PayrollException($run->isDraft() ? 'A draft is deleted, not voided.' : 'This run is already void.');
        }

        $wasReleased = $run->status === 'released';

        DB::transaction(function () use ($run, $reason, $by): void {
            $run->forceFill(['status' => 'void', 'voided_by' => $by->id, 'voided_at' => now(), 'void_reason' => $reason])->save();
            $this->settleLoans($run);
        });

        $this->log('updated', "Voided {$run->reference}", $run, ['reason' => $reason]);

        if ($wasReleased) {
            $run->payslips()->with('person.user')->get()->each(function (Payslip $payslip) use ($run, $by): void {
                $user = $payslip->person?->user;

                if ($user !== null) {
                    Notifier::toUser($user, 'A payslip was withdrawn', "Your payslip for {$run->periodLabel()} ({$run->reference}) was withdrawn by HR. A corrected one will follow.", route('payroll.me.index'), 'warning', 'payroll', $by);
                }
            });
        }
    }

    /**
     * @throws PayrollException
     */
    public function delete(PayrollRun $run): void
    {
        $this->assertDraft($run, 'Only a draft can be deleted. Void an approved or released run instead.');

        $reference = $run->reference;
        $run->delete();

        ActivityLogger::log(event: 'deleted', description: "Deleted the draft {$reference}", logName: 'payroll', subjectLabel: $reference);
    }

    /**
     * What a run was asked to do, by its kind.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function options(string $kind, array $input, PayrollRules $rules, CarbonImmutable $end): array
    {
        $contributions = $kind !== 'thirteenth_month' && (bool) ($input['contributions'] ?? true);

        return array_filter([
            'contributions' => $contributions,
            'contribution_share' => $contributions ? (new PayrollPeriods($rules))->contributionShare($end) : 0.0,
            'withhold_tax' => (bool) ($input['withhold_tax'] ?? $kind !== 'thirteenth_month'),
            'pay_items' => $kind === 'regular' ? (bool) ($input['pay_items'] ?? true) : null,
            'loans' => $kind !== 'thirteenth_month' ? (bool) ($input['loans'] ?? true) : null,
            'leave_conversion' => $kind === 'final_pay' ? (bool) ($input['leave_conversion'] ?? true) : null,
            'selection' => match (true) {
                ($input['employee_ids'] ?? null) !== null => 'chosen',
                ! empty($input['department_id']) => 'department',
                default => 'everyone',
            },
            'department' => ($input['employee_ids'] ?? null) === null && ! empty($input['department_id'])
                ? Department::query()->whereKey($input['department_id'])->value('name')
                : null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * A loan is paid off once its released and approved repayments reach the
     * principal — and active again when a void gives some back.
     */
    private function settleLoans(PayrollRun $run): void
    {
        $loanIds = PayslipLine::query()
            ->whereIn('payslip_id', $run->payslips()->select('id'))
            ->whereNotNull('employee_loan_id')
            ->distinct()
            ->pluck('employee_loan_id')
            ->all();

        $repaid = EmployeeLoan::repaid($loanIds);

        EmployeeLoan::query()->whereIn('id', $loanIds)->whereIn('status', ['active', 'paid'])->get()
            ->each(function (EmployeeLoan $loan) use ($repaid): void {
                $loan->forceFill(['status' => $loan->balance($repaid[$loan->id] ?? 0.0) <= 0 ? 'paid' : 'active'])->save();
            });
    }

    private function stamp(PayrollRun $run, User $by): void
    {
        $run->forceFill(['computed_by' => $by->id, 'computed_at' => now()])->save();
    }

    /**
     * @throws PayrollException
     */
    private function assertDraft(PayrollRun $run, ?string $message = null): void
    {
        if (! $run->isDraft()) {
            throw new PayrollException($message ?? match ($run->status) {
                'approved' => 'This run is approved, so its figures are locked. Take it back to a draft to change it.',
                'released' => 'This run is released, so its figures stand. Void it and generate it again to change them.',
                default => 'This run is void.',
            });
        }
    }

    /**
     * "PR-2026-0007" for a regular run, "TM-…" for a 13th month, "FP-…" for a
     * final pay: the year it ends in and a running number in the company.
     */
    private function nextReference(string $kind, int $year): string
    {
        $prefix = match ($kind) {
            'thirteenth_month' => 'TM',
            'final_pay' => 'FP',
            default => 'PR',
        }."-{$year}-";

        $last = PayrollRun::query()
            ->where('reference', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('reference')
            ->value('reference');

        $next = $last !== null ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(string $event, string $description, PayrollRun $run, array $properties = []): void
    {
        ActivityLogger::log(
            event: $event,
            description: $description,
            subject: $run,
            properties: $properties,
            logName: 'payroll',
            subjectLabel: $run->reference,
        );
    }
}
