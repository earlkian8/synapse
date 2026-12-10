<?php

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\PayItemType;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;

/*
| ADR 0118 — payroll end to end: generated in one go from attendance, checked
| and adjusted as a draft, approved, released to the people it pays (who are
| told and can read and download their own), voided with a reason.
|
| "Today" is Friday 2026-11-20 in Manila; runs are for 2026-12-01 to 12-15, so
| every day is still to come and counts as paid — a ₱30,000 monthly rate is a
| clean ₱15,000 basic, and the arithmetic below is exact:
|   SSS 750, PhilHealth 375, Pag-IBIG 100 (half the month's share each),
|   taxable 13,775 → withholding 503.75, net 13,271.25.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00', 'Asia/Manila'));
    testOrganization()->forceFill(['timezone' => 'Asia/Manila'])->save();
});

const PR_PERIOD = ['period_start' => '2026-12-01', 'period_end' => '2026-12-15', 'pay_date' => '2026-12-20'];

function prHr(): User
{
    return actingAsUserWith(['payroll.view', 'payroll.manage', 'payroll.approve', 'setup.payroll.view', 'setup.payroll.manage']);
}

/** An employee on ₱30,000 a month with an app account that may read their own payslips. */
function prPerson(array $attributes = []): Employee
{
    $user = User::factory()->create();
    $user->roles()->attach(makeRole('pr-staff', ['payroll.view-own']));

    return Employee::factory()->create([
        'user_id' => $user->id,
        'basic_salary' => 30000,
        'pay_basis' => 'monthly',
        'date_hired' => '2024-01-15',
        'bank_account_no' => '001122334455',
        'sss_no' => '34-1234567-8',
        'philhealth_no' => '12-345678901-2',
        'pagibig_no' => '1234-5678-9012',
        'tin' => '123-456-789-000',
        ...$attributes,
    ]);
}

function prGenerate(array $input = []): PayrollRun
{
    test()->post('/payroll/runs', ['kind' => 'regular', ...PR_PERIOD, ...$input])->assertRedirect();

    return PayrollRun::query()->latest('id')->firstOrFail();
}

// ── Generating ───────────────────────────────────────────────────────────────

test('one click works out everyone’s pay for the period as a draft', function () {
    prHr();
    $a = prPerson();
    prPerson();
    Employee::factory()->create(['basic_salary' => null]);

    $run = prGenerate();

    expect($run->reference)->toBe('PR-2026-0001')
        ->and($run->status)->toBe('draft')
        ->and($run->employee_count)->toBe(2)
        ->and((float) $run->net)->toBe(26542.5);

    assertToast('info', 'without a salary');

    $slip = Payslip::query()->where('employee_id', $a->id)->sole();

    expect((float) $slip->gross)->toBe(15000.0)
        ->and((float) $slip->net)->toBe(13271.25)
        ->and($slip->lines->pluck('amount', 'category')->map(fn ($v) => (float) $v)->all())
        ->toMatchArray(['basic' => 15000.0, 'sss' => 750.0, 'philhealth' => 375.0, 'pagibig' => 100.0, 'tax' => 503.75])
        ->and($slip->employee['name'])->toBe($a->full_name);

    $this->get("/payroll/runs/{$run->hashid}")->assertInertia(fn ($page) => $page
        ->component('payroll/run')
        ->has('payslips', 2)
        ->where('run.status', 'draft')
        ->where('selected', null));

    $this->get("/payroll/runs/{$run->hashid}?payslip={$slip->hashid}")
        ->assertInertia(fn ($page) => $page->where('selected.net', 13271.25));

    expect(ActivityLog::query()->where('log_name', 'payroll')->exists())->toBeTrue();
});

test('a department, or chosen people, can be paid alone', function () {
    prHr();
    $sales = Department::factory()->create();
    prPerson(['department_id' => $sales->id]);
    $other = prPerson();

    expect(prGenerate(['department_id' => $sales->id])->employee_count)->toBe(1);

    $run = prGenerate(['employee_ids' => [$other->id]]);

    expect($run->employee_count)->toBe(1)
        ->and($run->options['selection'])->toBe('chosen');
});

test('nobody is paid twice for the same days until the first run is voided', function () {
    prHr();
    prPerson();
    prGenerate();

    $this->post('/payroll/runs', ['kind' => 'regular', ...PR_PERIOD])->assertRedirect();

    assertToast('warning', 'already paid');
    expect(PayrollRun::count())->toBe(1);
});

test('a period is checked: in order, and not longer than two months', function () {
    prHr();

    $this->post('/payroll/runs', ['kind' => 'regular', 'period_start' => '2026-12-15', 'period_end' => '2026-12-01', 'pay_date' => '2026-12-20'])
        ->assertSessionHasErrors('period_end');
    $this->post('/payroll/runs', ['kind' => 'regular', 'period_start' => '2026-01-01', 'period_end' => '2026-06-30', 'pay_date' => '2026-07-05'])
        ->assertSessionHasErrors('period_end');
});

// ── The draft ────────────────────────────────────────────────────────────────

test('an adjustment is added to a draft payslip, and the tax is worked out again around it', function () {
    prHr();
    $person = prPerson();
    $run = prGenerate();
    $slip = Payslip::query()->where('employee_id', $person->id)->sole();

    $this->post("/payroll/payslips/{$slip->hashid}/lines", ['kind' => 'earning', 'label' => 'Sales incentive', 'amount' => 1000, 'is_taxable' => true])
        ->assertRedirect();

    $slip->refresh();
    $line = $slip->lines()->where('is_manual', true)->sole();

    // Taxable 14,775 × 24 = 354,600 → 15% of 104,600 = 15,690 → 653.75 a run.
    expect((float) $slip->gross)->toBe(16000.0)
        ->and((float) $slip->lines()->where('category', 'tax')->sum('amount'))->toBe(653.75)
        ->and((float) $run->refresh()->gross)->toBe(16000.0);

    // Recomputing from attendance keeps what was added by hand.
    $this->post("/payroll/runs/{$run->hashid}/recompute")->assertRedirect();
    $kept = $slip->lines()->where('is_manual', true)->sole();
    expect($kept->label)->toBe($line->label);

    $this->delete("/payroll/lines/{$kept->id}")->assertRedirect();
    expect((float) $slip->refresh()->gross)->toBe(15000.0);
});

test('a deduction that takes net pay below zero stops the run being approved', function () {
    prHr();
    $person = prPerson();
    $run = prGenerate();
    $slip = Payslip::query()->where('employee_id', $person->id)->sole();

    $this->post("/payroll/payslips/{$slip->hashid}/lines", ['kind' => 'deduction', 'label' => 'Unreturned laptop', 'amount' => 20000]);
    $this->patch("/payroll/runs/{$run->hashid}/approve")->assertRedirect();

    assertToast('warning', 'Net pay is negative');
    expect($run->refresh()->status)->toBe('draft');
});

test('people left out are added to a draft, and one can be taken out', function () {
    prHr();
    $first = prPerson();
    $run = prGenerate(['employee_ids' => [$first->id]]);
    $later = prPerson();

    $this->post("/payroll/runs/{$run->hashid}/people", ['employee_ids' => [$later->id]])->assertRedirect();
    expect($run->refresh()->employee_count)->toBe(2);

    $slip = Payslip::query()->where('employee_id', $later->id)->sole();
    $this->delete("/payroll/payslips/{$slip->hashid}")->assertRedirect();

    expect($run->refresh()->employee_count)->toBe(1);
});

// ── Approve, release, void ───────────────────────────────────────────────────

test('released, a payslip reaches its person, who is told; a draft never does', function () {
    prHr();
    $person = prPerson();
    $colleague = prPerson();
    $run = prGenerate();
    $mine = Payslip::query()->where('employee_id', $person->id)->sole();
    $theirs = Payslip::query()->where('employee_id', $colleague->id)->sole();
    $hr = auth()->user();

    $this->actingAs($person->user)->get("/payroll/me/{$mine->hashid}")->assertNotFound();

    $this->actingAs($hr)->patch("/payroll/runs/{$run->hashid}/release")->assertRedirect();
    assertToast('warning', 'Approve the run');

    $this->patch("/payroll/runs/{$run->hashid}/approve")->assertRedirect();
    $this->patch("/payroll/runs/{$run->hashid}/release")->assertRedirect();

    expect($run->refresh()->status)->toBe('released')
        ->and($person->user->notifications()->count())->toBe(1);

    $this->actingAs($person->user);
    $this->get('/payroll')->assertRedirect('/payroll/me');
    $this->get('/payroll/me')->assertInertia(fn ($page) => $page->component('payroll/me')->has('payslips', 1)->where('year.net', 13271.25));
    $this->get("/payroll/me/{$mine->hashid}")->assertInertia(fn ($page) => $page
        ->component('payroll/my-payslip')
        ->where('payslip.net', 13271.25)
        ->where('payslip.warnings', []));
    $this->get("/payroll/me/{$mine->hashid}/payslip.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get("/payroll/me/{$theirs->hashid}")->assertNotFound();
    $this->get('/payroll/runs')->assertForbidden();

    expect($mine->refresh()->viewed_at)->not->toBeNull();
});

test('a released run is voided with a reason, and its payslips are taken back', function () {
    prHr();
    $person = prPerson();
    $run = prGenerate();
    $slip = Payslip::query()->where('employee_id', $person->id)->sole();
    $hr = auth()->user();

    $this->patch("/payroll/runs/{$run->hashid}/approve");
    $this->patch("/payroll/runs/{$run->hashid}/release");

    $this->patch("/payroll/runs/{$run->hashid}/void", ['reason' => 'short'])->assertSessionHasErrors('reason');
    $this->patch("/payroll/runs/{$run->hashid}/void", ['reason' => 'Wrong cut-off dates were used.'])->assertRedirect();

    expect($run->refresh()->status)->toBe('void')
        ->and($run->void_reason)->toBe('Wrong cut-off dates were used.');

    $this->actingAs($person->user)->get("/payroll/me/{$slip->hashid}")->assertNotFound();

    // The days are free to be paid again.
    $this->actingAs($hr);
    expect(prGenerate()->reference)->toBe('PR-2026-0002');
});

test('a draft is deleted, never voided; an approved run is reopened to change it', function () {
    prHr();
    prPerson();
    $run = prGenerate();

    $this->patch("/payroll/runs/{$run->hashid}/void", ['reason' => 'Not needed after all.']);
    assertToast('warning', 'deleted, not voided');

    $this->patch("/payroll/runs/{$run->hashid}/approve");
    $this->patch("/payroll/runs/{$run->hashid}/reopen")->assertRedirect();
    expect($run->refresh()->status)->toBe('draft');

    $this->delete("/payroll/runs/{$run->hashid}")->assertRedirect('/payroll/runs');
    expect(PayrollRun::count())->toBe(0)->and(Payslip::count())->toBe(0);
});

// ── Pay items and loans ──────────────────────────────────────────────────────

test('a standing allowance is paid every run, tax-free when its kind is', function () {
    prHr();
    $person = prPerson();

    $this->post('/setup/payroll/items/standard')->assertRedirect();
    $rice = PayItemType::query()->where('code', 'RICE')->sole();
    $this->post("/payroll/people/{$person->id}/items", ['pay_item_type_id' => $rice->id, 'amount' => 1000])->assertRedirect();

    $slip = Payslip::query()->where('payroll_run_id', prGenerate()->id)->sole();

    expect((float) $slip->gross)->toBe(16000.0)
        ->and((float) $slip->lines()->where('category', 'tax')->sum('amount'))->toBe(503.75);
});

test('a loan is repaid run by run, counted once approved, and given back when voided', function () {
    prHr();
    $person = prPerson();

    $this->post("/payroll/people/{$person->id}/loans", ['type' => 'sss_salary', 'reference_no' => 'SL-1', 'principal' => 3000, 'amortization' => 1000, 'starts_on' => '2026-11-01'])
        ->assertRedirect();
    $loan = EmployeeLoan::sole();

    $run = prGenerate();
    expect((float) Payslip::sole()->lines()->where('category', 'loan')->sum('amount'))->toBe(1000.0)
        ->and($loan->balance())->toBe(3000.0);

    $this->patch("/payroll/runs/{$run->hashid}/approve");
    expect($loan->balance())->toBe(2000.0);

    // A loan with repayments is not deleted, only stopped.
    $this->delete("/payroll/loans/{$loan->id}");
    expect(EmployeeLoan::count())->toBe(1);

    $this->patch("/payroll/runs/{$run->hashid}/void", ['reason' => 'Run again with the right dates.']);
    expect($loan->balance())->toBe(3000.0);
});

// ── 13th month ───────────────────────────────────────────────────────────────

test('the 13th month is a twelfth of the basic pay released in the year', function () {
    prHr();
    prPerson();
    $run = prGenerate();
    $this->patch("/payroll/runs/{$run->hashid}/approve");
    $this->patch("/payroll/runs/{$run->hashid}/release");

    $this->post('/payroll/runs', ['kind' => 'thirteenth_month', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'pay_date' => '2026-12-22'])
        ->assertRedirect();

    $thirteenth = PayrollRun::query()->where('kind', 'thirteenth_month')->sole();
    $slip = $thirteenth->payslips()->sole();

    // 15,000 ÷ 12, tax-free, nothing else taken.
    expect($thirteenth->reference)->toBe('TM-2026-0001')
        ->and((float) $slip->net)->toBe(1250.0)
        ->and(collect($slip->warnings)->pluck('code'))->toContain('partial_year');
});

// ── Exports ──────────────────────────────────────────────────────────────────

test('a run downloads as a register, a bank file and a ZIP of payslips; a month as remittances', function () {
    prHr();
    $person = prPerson();
    prPerson(['bank_account_no' => null]);
    $run = prGenerate();

    $this->get("/payroll/runs/{$run->hashid}/register.xlsx")->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->get("/payroll/runs/{$run->hashid}/register.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $csv = $this->get("/payroll/runs/{$run->hashid}/register.csv")->assertOk()->streamedContent();
    expect($csv)->toContain($person->full_name)->toContain('13271.25');

    $bank = $this->get("/payroll/runs/{$run->hashid}/bank.csv")->assertOk()->streamedContent();
    expect(substr_count(trim($bank), "\n"))->toBe(1)   // a header and the one person with an account
        ->and($bank)->toContain('001122334455');

    $this->get("/payroll/runs/{$run->hashid}/payslips.zip")->assertOk()->assertHeader('Content-Type', 'application/zip');
    $this->get('/payroll/payslips/'.Payslip::query()->where('employee_id', $person->id)->value('id').'/payslip.pdf')->assertNotFound();

    $this->patch("/payroll/runs/{$run->hashid}/approve");
    $this->patch("/payroll/runs/{$run->hashid}/release");

    $this->get('/payroll/remittances?month=2026-12')->assertInertia(fn ($page) => $page
        ->component('payroll/remittances')
        ->where('remittances.sss.totals.employee_share', 1500)
        ->has('remittances.tax.rows', 2));
    $this->get('/payroll/remittances/2026-12.xlsx')->assertOk();
    expect($this->get('/payroll/remittances/2026-12/philhealth.csv')->assertOk()->streamedContent())->toContain('12-345678901-2');
});

// ── Who sees what ────────────────────────────────────────────────────────────

test('payroll is HR’s: seeing, changing and approving are separate permissions', function () {
    prPerson();

    actingAsUserWith(['payroll.view']);
    $this->get('/payroll/runs')->assertOk();
    $this->get('/payroll/people')->assertOk();
    $this->post('/payroll/runs', ['kind' => 'regular', ...PR_PERIOD])->assertForbidden();

    actingAsUserWith(['payroll.view', 'payroll.manage']);
    $run = prGenerate();
    $this->patch("/payroll/runs/{$run->hashid}/approve")->assertForbidden();

    actingAsUserWith([]);
    $this->get('/payroll')->assertForbidden();
    $this->get('/payroll/me')->assertForbidden();
});

// ── The app ──────────────────────────────────────────────────────────────────

test('the app lists one’s own released payslips and opens the PDF from a short-lived link', function () {
    prHr();
    $person = prPerson();
    $run = prGenerate();
    $slip = Payslip::sole();
    $this->patch("/payroll/runs/{$run->hashid}/approve");
    $this->patch("/payroll/runs/{$run->hashid}/release");

    Sanctum::actingAs($person->user);

    $this->getJson('/api/payslips')->assertOk()->assertJsonCount(1, 'data.payslips');
    $this->getJson("/api/payslips/{$slip->hashid}")->assertOk()->assertJsonPath('data.net', 13271.25);
    $this->getJson('/api/payslips/nope')->assertNotFound();

    $url = $this->postJson("/api/payslips/{$slip->hashid}/pdf-link")->assertOk()->json('data.url');

    $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get($url.'x')->assertForbidden();
});

// ── Settings ─────────────────────────────────────────────────────────────────

test('the settings are saved whole and checked, and a run keeps the ones it was worked out with', function () {
    prHr();
    prPerson();

    $this->get('/setup/payroll')->assertInertia(fn ($page) => $page
        ->component('setup/payroll')
        ->where('saved', false)
        ->where('settings.frequency', 'semi_monthly')
        ->where('settings.convertible_leave', ['VL', 'SIL']));

    $run = prGenerate();

    $settings = PayrollSetting::rules()->toArray();
    $this->put('/setup/payroll', [...$settings, 'frequency' => 'fortnightly'])->assertSessionHasErrors('frequency');
    $this->put('/setup/payroll', [...$settings, 'premiums' => [...$settings['premiums'], 'overtime' => 1.5], 'frequency' => 'monthly'])
        ->assertRedirect();

    expect(PayrollSetting::rules()->frequency)->toBe('monthly')
        ->and(PayrollSetting::rules()->premiums['overtime'])->toBe(1.5)
        ->and($run->refresh()->payrollRules()->frequency)->toBe('semi_monthly');
});
