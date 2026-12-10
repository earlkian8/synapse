<?php

namespace App\Support\Payroll;

use App\Models\PayrollRun;
use App\Models\Payslip;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a month's payroll owes the government (ADR 0118): each person's SSS,
 * PhilHealth and Pag-IBIG contributions — theirs and the employer's — and the
 * tax withheld from them, for the contribution lists and the BIR 1601-C.
 *
 * A month is every **released** run whose period ends in it, so the two runs of
 * a semi-monthly payroll add up to the month's contribution. The figures are
 * the ones frozen on the payslips, never worked out again.
 */
class Remittances
{
    /**
     * @return array{runs: list<array{hashid: string, reference: string, period_label: string, kind_label: string}>, sss: array{rows: list<array<string, mixed>>, totals: array<string, float>}, philhealth: array{rows: list<array<string, mixed>>, totals: array<string, float>}, pagibig: array{rows: list<array<string, mixed>>, totals: array<string, float>}, tax: array{rows: list<array<string, mixed>>, totals: array<string, float>}}
     */
    public function forMonth(CarbonImmutable $month): array
    {
        $runs = PayrollRun::query()
            ->where('status', 'released')
            ->whereBetween('period_end', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->orderBy('period_end')
            ->get();

        $payslips = Payslip::query()
            ->whereIn('payroll_run_id', $runs->pluck('id'))
            ->with(['lines' => fn ($q) => $q->whereIn('category', ['tax', 'tax_refund'])])
            ->get()
            ->groupBy('employee_id');

        $people = $payslips->map(function (Collection $slips): array {
            /** @var Payslip $latest */
            $latest = $slips->sortByDesc('period_end')->first();
            // A refund on final pay settles the year: it is withheld tax given
            // back, so the month's tax is net of it and it is not pay.
            $lines = fn (string $category) => Money::sum($slips->flatMap(fn (Payslip $p) => $p->lines->where('category', $category)->pluck('amount')));
            $refunded = $lines('tax_refund');
            $c = fn (string $agency, string $field): float => Money::sum($slips->map(fn (Payslip $p): float => (float) ($p->contributions[$agency][$field] ?? 0)));

            return [
                'employee' => $latest->employee,
                'sss' => [
                    'credit' => (float) ($slips->max(fn (Payslip $p): float => (float) ($p->contributions['sss']['credit'] ?? 0))),
                    'employee' => $c('sss', 'employee'),
                    'employer' => $c('sss', 'employer'),
                    'ec' => $c('sss', 'ec'),
                    'mpf_employee' => $c('sss', 'mpf_employee'),
                    'mpf_employer' => $c('sss', 'mpf_employer'),
                ],
                'philhealth' => ['basis' => (float) ($latest->contributions['philhealth']['basis'] ?? 0), 'employee' => $c('philhealth', 'employee'), 'employer' => $c('philhealth', 'employer')],
                'pagibig' => ['basis' => (float) ($latest->contributions['pagibig']['basis'] ?? 0), 'employee' => $c('pagibig', 'employee'), 'employer' => $c('pagibig', 'employer')],
                'gross' => Money::round(Money::sum($slips->pluck('gross')) - $refunded),
                'taxable' => Money::sum($slips->pluck('taxable')),
                'tax' => Money::round($lines('tax') - $refunded),
            ];
        })->sortBy(fn (array $p): string => mb_strtolower((string) ($p['employee']['name'] ?? '')))->values();

        $sss = $people->filter(fn (array $p): bool => $p['sss']['employee'] + $p['sss']['employer'] > 0)->map(fn (array $p): array => [
            'name' => $p['employee']['name'] ?? '',
            'employee_no' => $p['employee']['employee_no'] ?? null,
            'number' => $p['employee']['sss_no'] ?? null,
            'credit' => $p['sss']['credit'],
            'employee_share' => $p['sss']['employee'],
            'employer_share' => $p['sss']['employer'],
            'ec' => $p['sss']['ec'],
            'mpf' => Money::round($p['sss']['mpf_employee'] + $p['sss']['mpf_employer']),
            'total' => Money::sum([$p['sss']['employee'], $p['sss']['employer'], $p['sss']['ec']]),
        ])->values();

        $agency = fn (string $key) => $people->filter(fn (array $p): bool => $p[$key]['employee'] + $p[$key]['employer'] > 0)->map(fn (array $p): array => [
            'name' => $p['employee']['name'] ?? '',
            'employee_no' => $p['employee']['employee_no'] ?? null,
            'number' => $p['employee'][$key === 'philhealth' ? 'philhealth_no' : 'pagibig_no'] ?? null,
            'basis' => $p[$key]['basis'],
            'employee_share' => $p[$key]['employee'],
            'employer_share' => $p[$key]['employer'],
            'total' => Money::sum([$p[$key]['employee'], $p[$key]['employer']]),
        ])->values();

        $tax = $people->map(fn (array $p): array => [
            'name' => $p['employee']['name'] ?? '',
            'employee_no' => $p['employee']['employee_no'] ?? null,
            'number' => $p['employee']['tin'] ?? null,
            'gross' => $p['gross'],
            'non_taxable' => Money::round($p['gross'] - $p['taxable']),
            'taxable' => $p['taxable'],
            'tax' => $p['tax'],
        ])->values();

        $philhealth = $agency('philhealth');
        $pagibig = $agency('pagibig');

        return [
            'runs' => $runs->map(fn (PayrollRun $run): array => ['hashid' => $run->hashid, 'reference' => $run->reference, 'period_label' => $run->periodLabel(), 'kind_label' => $run->kindLabel()])->all(),
            'sss' => ['rows' => $sss->all(), 'totals' => $this->totals($sss, ['employee_share', 'employer_share', 'ec', 'mpf', 'total'])],
            'philhealth' => ['rows' => $philhealth->all(), 'totals' => $this->totals($philhealth, ['employee_share', 'employer_share', 'total'])],
            'pagibig' => ['rows' => $pagibig->all(), 'totals' => $this->totals($pagibig, ['employee_share', 'employer_share', 'total'])],
            'tax' => ['rows' => $tax->all(), 'totals' => $this->totals($tax, ['gross', 'non_taxable', 'taxable', 'tax'])],
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  list<string>  $fields
     * @return array<string, float>
     */
    private function totals(Collection $rows, array $fields): array
    {
        return collect($fields)->mapWithKeys(fn (string $field): array => [$field => Money::sum($rows->pluck($field))])->all();
    }
}
