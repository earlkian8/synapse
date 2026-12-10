<?php

namespace App\Support\Payroll;

/**
 * The government's share of pay (ADR 0118): the monthly SSS, PhilHealth and
 * Pag-IBIG contributions on a monthly compensation, and the tax withheld from a
 * period's taxable pay — each by the tables in the {@see PayrollRules} the run
 * was made under.
 *
 * Contributions are worked out on the person's **monthly** basic (a daily rate
 * is turned into one by the days-per-year factor) and then shared across the
 * month's runs by the schedule; that keeps a person's contribution the same
 * every month, as the agencies expect to receive it.
 */
final readonly class Statutory
{
    public function __construct(private PayrollRules $rules) {}

    /**
     * SSS: the monthly salary credit for the compensation, the employee's and
     * employer's shares of it (the Mandatory Provident Fund part included and
     * also given on its own), and the employer's EC.
     *
     * @return array{credit: float, employee: float, employer: float, ec: float, mpf_employee: float, mpf_employer: float}
     */
    public function sss(float $monthly): array
    {
        $table = $this->rules->statutory['sss'];

        if ($monthly <= 0) {
            return ['credit' => 0.0, 'employee' => 0.0, 'employer' => 0.0, 'ec' => 0.0, 'mpf_employee' => 0.0, 'mpf_employer' => 0.0];
        }

        $step = max(1.0, $table['credit_step']);
        // Each credit covers ₱250 either side of it: ₱5,250 to ₱5,749.99 is ₱5,500.
        $credit = floor(($monthly + $step / 2) / $step) * $step;
        $credit = max($table['min_credit'], min($table['max_credit'], $credit));
        $mpf = max(0.0, $credit - $table['mpf_above']);

        return [
            'credit' => $credit,
            'employee' => Money::round($credit * $table['employee_rate']),
            'employer' => Money::round($credit * $table['employer_rate']),
            'ec' => $credit >= $table['ec_high_from'] ? $table['ec_high'] : $table['ec_low'],
            'mpf_employee' => Money::round($mpf * $table['employee_rate']),
            'mpf_employer' => Money::round($mpf * $table['employer_rate']),
        ];
    }

    /**
     * PhilHealth: the premium on the salary held between the floor and the
     * ceiling, shared equally; an odd centavo goes to the employer.
     *
     * @return array{basis: float, employee: float, employer: float}
     */
    public function philhealth(float $monthly): array
    {
        $table = $this->rules->statutory['philhealth'];

        if ($monthly <= 0) {
            return ['basis' => 0.0, 'employee' => 0.0, 'employer' => 0.0];
        }

        $basis = max($table['floor'], min($table['ceiling'], $monthly));
        $premium = Money::round($basis * $table['rate']);
        $employee = floor($premium * 100 / 2) / 100;

        return ['basis' => $basis, 'employee' => $employee, 'employer' => Money::round($premium - $employee)];
    }

    /**
     * Pag-IBIG: each share on the compensation up to its maximum, the employee
     * paying the lower rate at or below the threshold.
     *
     * @return array{basis: float, employee: float, employer: float}
     */
    public function pagibig(float $monthly): array
    {
        $table = $this->rules->statutory['pagibig'];

        if ($monthly <= 0) {
            return ['basis' => 0.0, 'employee' => 0.0, 'employer' => 0.0];
        }

        $basis = min($table['max_compensation'], $monthly);
        $employeeRate = $monthly <= $table['low_up_to'] ? $table['employee_rate_low'] : $table['employee_rate'];

        return [
            'basis' => $basis,
            'employee' => Money::round($basis * $employeeRate),
            'employer' => Money::round($basis * $table['employer_rate']),
        ];
    }

    /**
     * Tax on a year's taxable income, by the annual table.
     */
    public function annualTax(float $income): float
    {
        if ($income <= 0) {
            return 0.0;
        }

        $bracket = $this->rules->taxTable[0];

        foreach ($this->rules->taxTable as $row) {
            if ($income > $row['over']) {
                $bracket = $row;
            }
        }

        return Money::round($bracket['base'] + $bracket['rate'] * ($income - $bracket['over']));
    }

    /**
     * Tax to withhold from one run's taxable pay: annualised by the runs in a
     * year, taxed by the annual table, and divided back — which is how BIR's
     * daily, weekly, semi-monthly and monthly tables are built.
     */
    public function withholding(float $taxable): float
    {
        if ($taxable <= 0) {
            return 0.0;
        }

        $periods = $this->rules->periodsPerYear();

        return Money::round($this->annualTax($taxable * $periods) / $periods);
    }
}
