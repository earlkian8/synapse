<?php

namespace App\Support\Payroll;

use App\Models\Employee;
use App\Models\OffboardingCase;
use App\Models\Payslip;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who a payroll run pays (ADR 0118).
 *
 * Everybody employed at some point in the dates with a salary on their record:
 * hired on or before the last day, and either still with the company (active,
 * on leave or suspended) or leaving with a last working day on or after the
 * first. Archived records are never paid. Somebody already paid for any of the
 * dates in another run that was not voided is left out of a regular run, so
 * nobody is paid twice for a day.
 */
class PayrollRoster
{
    /** Employment statuses of people still with the company. */
    public const EMPLOYED = ['active', 'on_leave', 'suspended'];

    /**
     * Everybody the dates could pay, with or without a salary.
     *
     * @return Builder<Employee>
     */
    public function employedBetween(string $start, string $end): Builder
    {
        return Employee::query()
            ->where(fn (Builder $q) => $q->whereNull('date_hired')->orWhereDate('date_hired', '<=', $end))
            ->where(fn (Builder $q) => $q
                ->whereIn('employment_status', self::EMPLOYED)
                ->orWhereHas('offboardingCase', fn (Builder $c) => $c
                    ->where('status', '!=', 'cancelled')
                    ->whereDate('last_working_day', '>=', $start)));
    }

    /**
     * Those of them a run can pay: with a salary on their record.
     *
     * @return Builder<Employee>
     */
    public function payable(string $start, string $end): Builder
    {
        return $this->employedBetween($start, $end)->where('basic_salary', '>', 0);
    }

    /**
     * Of these people, who already has pay for any of the dates in a regular or
     * final-pay run that was not voided — keyed by employee id, with the run's
     * reference.
     *
     * @param  list<int>  $ids
     * @return Collection<int, string>
     */
    public function alreadyPaid(array $ids, string $start, string $end, ?int $exceptRunId = null): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return Payslip::query()
            ->with('run:id,reference')
            ->whereIn('employee_id', $ids)
            ->whereDate('period_start', '<=', $end)
            ->whereDate('period_end', '>=', $start)
            ->whereHas('run', fn (Builder $q) => $q
                ->whereIn('kind', ['regular', 'final_pay'])
                ->where('status', '!=', 'void')
                ->when($exceptRunId !== null, fn (Builder $r) => $r->whereKeyNot($exceptRunId)))
            ->get(['id', 'employee_id', 'payroll_run_id'])
            ->mapWithKeys(fn (Payslip $payslip): array => [$payslip->employee_id => (string) $payslip->run?->reference]);
    }

    /**
     * People leaving, for final pay: an exit that was not cancelled, with a last
     * working day — the latest first — and the dates their final pay would cover:
     * from the day after they were last paid (or the first of their last month)
     * to their last day.
     *
     * @return list<array{employee: Employee, case: OffboardingCase, period_start: string, period_end: string}>
     */
    public function leavers(): array
    {
        $cases = OffboardingCase::query()
            ->with(['employee' => fn ($q) => $q->withTrashed()->with('department:id,name')])
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('last_working_day')
            ->orderByDesc('last_working_day')
            ->limit(200)
            ->get()
            ->filter(fn (OffboardingCase $case): bool => $case->employee !== null && ! $case->employee->trashed());

        $lastPaid = Payslip::query()
            ->whereIn('employee_id', $cases->pluck('employee_id'))
            ->whereHas('run', fn (Builder $q) => $q->whereIn('kind', ['regular', 'final_pay'])->where('status', '!=', 'void'))
            ->selectRaw('employee_id, max(period_end) as last_end')
            ->groupBy('employee_id')
            ->pluck('last_end', 'employee_id');

        return $cases->map(function (OffboardingCase $case) use ($lastPaid): array {
            $end = CarbonImmutable::parse($case->last_working_day);
            $paidTo = $lastPaid->get($case->employee_id);
            $start = $paidTo !== null ? CarbonImmutable::parse($paidTo)->addDay() : $end->startOfMonth();

            return [
                'employee' => $case->employee,
                'case' => $case,
                'period_start' => ($start->gt($end) ? $end : $start)->toDateString(),
                'period_end' => $end->toDateString(),
            ];
        })->values()->all();
    }
}
