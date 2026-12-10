<?php

namespace App\Support\Payroll;

use App\Models\PayslipLine;

/**
 * A payslip being worked out (ADR 0118): its lines, in the order they print,
 * the figures behind them, and what HR should know about it. The
 * {@see PayrollCalculator} fills it; the {@see PayrollEngine} writes it.
 */
final class PayslipDraft
{
    /** @var list<array<string, mixed>> */
    public array $lines = [];

    /** @var array<string, mixed> The days and minutes behind the pay, or a 13th month's basis. */
    public array $figures = [];

    /** @var array<string, mixed> */
    public array $contributions = [];

    /** @var list<array{code: string, message: string}> */
    public array $warnings = [];

    public float $employerCost = 0.0;

    public function __construct(
        public readonly float $monthlyRate,
        public readonly float $dailyRate,
        public readonly float $hourlyRate,
    ) {}

    /**
     * Add a line. Zero amounts are left off: a payslip lists what was paid or
     * taken, not what wasn't.
     *
     * @param  array<string, mixed>  $extra
     */
    public function add(
        string $kind,
        string $category,
        string $label,
        float $amount,
        int $sort,
        ?float $quantity = null,
        ?string $unit = null,
        ?float $rate = null,
        bool $taxable = false,
        array $extra = [],
    ): void {
        $amount = Money::round($amount);

        if ($amount == 0.0) {
            return;
        }

        $this->lines[] = [
            'kind' => $kind,
            'category' => $category,
            'label' => mb_substr($label, 0, 120),
            'quantity' => $quantity === null ? null : round($quantity, 2),
            'unit' => $unit,
            'rate' => $rate === null ? null : round($rate, 4),
            'amount' => $amount,
            'is_taxable' => $kind === 'earning' && $taxable,
            'is_manual' => false,
            'pay_item_type_id' => null,
            'employee_loan_id' => null,
            'created_by' => null,
            'sort' => $sort,
            ...$extra,
        ];
    }

    public function warn(string $code, string $message): void
    {
        $this->warnings[] = ['code' => $code, 'message' => $message];
    }

    public function gross(): float
    {
        return Money::sum(array_column($this->of('earning'), 'amount'));
    }

    public function deductions(): float
    {
        return Money::sum(array_column($this->of('deduction'), 'amount'));
    }

    public function net(): float
    {
        return Money::round($this->gross() - $this->deductions());
    }

    /**
     * Taxable pay: the taxable earnings, less the employee's government
     * contributions (which the Tax Code leaves out of taxable compensation).
     */
    public function taxable(): float
    {
        $earnings = Money::sum(array_column(array_filter($this->lines, fn (array $l): bool => $l['kind'] === 'earning' && $l['is_taxable']), 'amount'));
        $statutory = Money::sum(array_column(array_filter($this->lines, fn (array $l): bool => in_array($l['category'], PayslipLine::STATUTORY, true)), 'amount'));

        return max(0.0, Money::round($earnings - $statutory));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function of(string $kind): array
    {
        return array_values(array_filter($this->lines, fn (array $line): bool => $line['kind'] === $kind));
    }

    /** The lines in printing order. */
    public function sorted(): array
    {
        $lines = $this->lines;
        usort($lines, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return $lines;
    }
}
