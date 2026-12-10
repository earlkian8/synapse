<?php

namespace App\Support\Payroll;

use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayItem;
use App\Models\PayItemType;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * What a person is paid or charged every run (ADR 0118): their standing
 * allowances and deductions, and the loans repaid out of their pay; and the
 * company's payroll settings and kinds of pay item. Every change is logged —
 * by what changed, never by the amount.
 */
class PaySetup
{
    /**
     * The kinds most Philippine companies start with. The de minimis benefits
     * (rice, clothing, laundry, medical cash) are tax-free up to their ceilings,
     * so they are marked not taxable.
     *
     * @var list<array{code: string, name: string, kind: string, is_taxable: bool, description: string}>
     */
    public const STANDARD_TYPES = [
        ['code' => 'RICE', 'name' => 'Rice subsidy', 'kind' => 'earning', 'is_taxable' => false, 'description' => 'De minimis: tax-free up to ₱2,000 a month.'],
        ['code' => 'CLOTH', 'name' => 'Uniform & clothing allowance', 'kind' => 'earning', 'is_taxable' => false, 'description' => 'De minimis: tax-free up to ₱8,000 a year.'],
        ['code' => 'LAUNDRY', 'name' => 'Laundry allowance', 'kind' => 'earning', 'is_taxable' => false, 'description' => 'De minimis: tax-free up to ₱400 a month.'],
        ['code' => 'MEDCASH', 'name' => 'Medical cash allowance', 'kind' => 'earning', 'is_taxable' => false, 'description' => 'De minimis, for dependants: tax-free up to ₱1,875 a semester.'],
        ['code' => 'TRANSPO', 'name' => 'Transportation allowance', 'kind' => 'earning', 'is_taxable' => true, 'description' => 'Taxable unless it is reimbursement of actual, receipted costs.'],
        ['code' => 'COMM', 'name' => 'Communication allowance', 'kind' => 'earning', 'is_taxable' => true, 'description' => null],
        ['code' => 'MEAL', 'name' => 'Meal allowance', 'kind' => 'earning', 'is_taxable' => true, 'description' => null],
        ['code' => 'CANTEEN', 'name' => 'Canteen charges', 'kind' => 'deduction', 'is_taxable' => false, 'description' => null],
        ['code' => 'UNIFORM', 'name' => 'Uniform deduction', 'kind' => 'deduction', 'is_taxable' => false, 'description' => null],
        ['code' => 'COOP', 'name' => 'Cooperative share', 'kind' => 'deduction', 'is_taxable' => false, 'description' => null],
    ];

    // ── Settings ─────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $settings  As validated by PayrollSettingsRequest.
     */
    public function saveSettings(array $settings): PayrollSetting
    {
        $rules = PayrollRules::fromArray($settings);
        $setting = PayrollSetting::query()->firstOrNew();
        $setting->fill([
            'pay_frequency' => $rules->frequency,
            'first_cutoff_day' => $rules->firstCutoffDay,
            'week_ends_on' => $rules->weekEndsOn,
            'pay_day_lag' => $rules->payDayLag,
            'contribution_timing' => $rules->contributionTiming,
            'days_per_year' => $rules->daysPerYear,
            'hours_per_day' => $rules->hoursPerDay,
            'premiums' => $rules->premiums,
            'statutory' => $rules->statutory,
            'tax_table' => $rules->taxTable,
            'thirteenth_month_exempt' => $rules->thirteenthMonthExempt,
            'convertible_leave' => $rules->convertibleLeave,
        ])->save();

        ActivityLogger::log(event: 'updated', description: 'Updated the payroll settings', subject: $setting, logName: 'payroll', subjectLabel: 'Payroll settings');

        return $setting;
    }

    /**
     * Add the standard kinds a company does not have yet (by code).
     */
    public function addStandardTypes(): int
    {
        $have = PayItemType::withTrashed()->pluck('code')->map(fn (string $code): string => mb_strtoupper($code))->all();
        $added = 0;

        foreach (self::STANDARD_TYPES as $type) {
            if (! in_array($type['code'], $have, true)) {
                PayItemType::create($type);
                $added++;
            }
        }

        if ($added > 0) {
            ActivityLogger::log(event: 'created', description: "Added {$added} standard pay item ".str('kind')->plural($added), logName: 'payroll', subjectLabel: 'Pay items');
        }

        return $added;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function saveType(?PayItemType $type, array $attributes): PayItemType
    {
        $attributes['code'] = mb_strtoupper(trim((string) $attributes['code']));
        $attributes['is_taxable'] = ($attributes['kind'] ?? $type?->kind) === 'earning' && (bool) ($attributes['is_taxable'] ?? false);
        $type ??= new PayItemType;
        $creating = ! $type->exists;
        $type->fill($attributes)->save();

        $this->log($creating ? 'created' : 'updated', ($creating ? 'Added' : 'Updated')." the pay item {$type->name}", $type, $type->name);

        return $type;
    }

    public function archiveType(PayItemType $type): void
    {
        $type->delete();
        $this->log('deleted', "Archived the pay item {$type->name}", $type, $type->name);
    }

    // ── A person's pay items ─────────────────────────────────────────────────

    /**
     * @param  array{pay_item_type_id: int, amount: float|string, starts_on?: ?string, ends_on?: ?string, note?: ?string}  $attributes
     */
    public function addItem(Employee $employee, array $attributes, User $by): EmployeePayItem
    {
        $item = $employee->payItems()->create([...$attributes, 'created_by' => $by->id]);
        $item->load('type');

        $this->log('created', "Gave {$employee->full_name} the pay item {$item->type?->name}", $employee, $employee->full_name);

        return $item;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateItem(EmployeePayItem $item, array $attributes): void
    {
        $item->update($attributes);
        $item->loadMissing(['type', 'employee']);

        $this->log('updated', "Changed {$item->employee?->full_name}'s pay item {$item->type?->name}", $item->employee, $item->employee?->full_name);
    }

    public function removeItem(EmployeePayItem $item): void
    {
        $item->loadMissing(['type', 'employee']);
        $item->delete();

        $this->log('deleted', "Removed {$item->employee?->full_name}'s pay item {$item->type?->name}", $item->employee, $item->employee?->full_name);
    }

    // ── Loans ────────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function addLoan(Employee $employee, array $attributes, User $by): EmployeeLoan
    {
        $loan = $employee->loans()->create([...$attributes, 'status' => 'active', 'created_by' => $by->id]);

        $this->log('created', "Recorded a {$loan->label()} for {$employee->full_name}", $employee, $employee->full_name);

        return $loan;
    }

    /**
     * Change a loan's terms, or stop or resume its deductions. The principal
     * cannot go below what has been repaid.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws PayrollException
     */
    public function updateLoan(EmployeeLoan $loan, array $attributes): void
    {
        $repaid = EmployeeLoan::repaid([$loan->id])[$loan->id] ?? 0.0;

        if (isset($attributes['principal']) && (float) $attributes['principal'] < $repaid) {
            throw new PayrollException('The principal cannot be less than the '.Money::format($repaid).' already repaid.');
        }

        $loan->fill($attributes);

        if (($attributes['status'] ?? null) === 'active' || $loan->status === 'paid') {
            $loan->status = $loan->balance($repaid) <= 0 ? 'paid' : 'active';
        }

        $loan->save();
        $loan->loadMissing('employee');

        $this->log('updated', "Changed {$loan->employee?->full_name}'s {$loan->label()}".($loan->status === 'stopped' ? ': deductions stopped' : ''), $loan->employee, $loan->employee?->full_name);
    }

    /**
     * @throws PayrollException
     */
    public function removeLoan(EmployeeLoan $loan): void
    {
        if ($loan->lines()->exists()) {
            throw new PayrollException('Repayments of this loan are on payslips, so it stays on record. Stop its deductions instead.');
        }

        $loan->loadMissing('employee');
        $loan->delete();

        $this->log('deleted', "Removed {$loan->employee?->full_name}'s {$loan->label()}", $loan->employee, $loan->employee?->full_name);
    }

    private function log(string $event, string $description, ?Model $subject, ?string $label): void
    {
        ActivityLogger::log(event: $event, description: $description, subject: $subject, logName: 'payroll', subjectLabel: $label);
    }
}
