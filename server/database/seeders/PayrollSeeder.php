<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\PayItemType;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Support\OrganizationClock;
use App\Support\Payroll\PayrollException;
use App\Support\Payroll\PayrollPeriods;
use App\Support\Payroll\PayrollRules;
use App\Support\Payroll\PayrollWorkflow;
use App\Support\Payroll\PaySetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Demo payroll (ADR 0118), on the attendance seeded before it: the 2025 rates
 * saved on a twice-a-month schedule, the common allowances and deductions with
 * a spread of people on them, a handful of SSS and Pag-IBIG loans, last
 * period's payroll approved and released (so the mobile employee has a payslip
 * and Remittances has a month), and the period after it generated as a draft to
 * check. Generated through the workflow, as HR would. Idempotent.
 */
class PayrollSeeder extends Seeder
{
    public function run(): void
    {
        if (PayrollRun::query()->exists()) {
            return;
        }

        $hr = User::query()->where('email', DatabaseSeeder::ACCOUNT_EMAIL)->first();

        if ($hr === null) {
            return;
        }

        mt_srand(1118);
        $setup = app(PaySetup::class);

        if (! PayrollSetting::query()->exists()) {
            $setup->saveSettings(PayrollRules::defaults()->toArray());
        }

        $setup->addStandardTypes();
        $types = PayItemType::query()->pluck('id', 'code');
        $people = Employee::query()->where('employment_status', 'active')->where('basic_salary', '>', 0)->orderBy('id')->get();
        $since = CarbonImmutable::parse(OrganizationClock::today())->subMonths(3)->startOfMonth()->toDateString();

        foreach ($people as $employee) {
            // Most get the rice subsidy; field roles a transport allowance; some pay into the co-op.
            if (mt_rand(1, 100) <= 70) {
                $setup->addItem($employee, ['pay_item_type_id' => $types['RICE'], 'amount' => 1000, 'starts_on' => $since], $hr);
            }

            if (mt_rand(1, 100) <= 25) {
                $setup->addItem($employee, ['pay_item_type_id' => $types['TRANSPO'], 'amount' => 750], $hr);
            }

            if (mt_rand(1, 100) <= 15) {
                $setup->addItem($employee, ['pay_item_type_id' => $types['COOP'], 'amount' => 250, 'note' => 'Monthly share capital'], $hr);
            }

            if (mt_rand(1, 100) <= 8) {
                $sss = mt_rand(0, 1) === 1;
                $principal = $sss ? 20000 : 30000;

                $setup->addLoan($employee, [
                    'type' => $sss ? 'sss_salary' : 'pagibig_multi_purpose',
                    'reference_no' => ($sss ? 'SL-' : 'MPL-').mt_rand(100000, 999999),
                    'principal' => $principal,
                    'amortization' => $sss ? 917.50 : 1250,
                    'starts_on' => $since,
                ], $hr);
            }
        }

        // Last period, released; the one after it, a draft to check.
        $rules = PayrollSetting::rules();
        $periods = new PayrollPeriods($rules);
        $today = CarbonImmutable::parse(OrganizationClock::today());
        [$lastStart, $lastEnd] = $periods->before($today);
        [$olderStart, $olderEnd] = $periods->before($lastStart);
        $workflow = app(PayrollWorkflow::class);

        $released = $workflow->generate([
            'kind' => 'regular',
            'period_start' => $olderStart->toDateString(),
            'period_end' => $olderEnd->toDateString(),
            'pay_date' => $periods->payDate($olderEnd)->toDateString(),
        ], $hr)['run'];

        try {
            $workflow->approve($released, $hr);
            $workflow->release($released, $hr);
        } catch (PayrollException) {
            // Left a draft: something on it needs a look first, as it would for HR.
        }

        $workflow->generate([
            'kind' => 'regular',
            'period_start' => $lastStart->toDateString(),
            'period_end' => $lastEnd->toDateString(),
            'pay_date' => $periods->payDate($lastEnd)->toDateString(),
            'notes' => 'Check the overtime flagged before approving.',
        ], $hr);
    }
}
