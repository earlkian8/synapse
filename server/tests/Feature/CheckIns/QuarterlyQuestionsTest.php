<?php

use App\Models\ActivityLog;
use App\Models\CheckIn;
use App\Models\CheckInPulse;
use App\Models\Employee;
use App\Support\CheckIns\CheckInPeriod;
use App\Support\CheckIns\CheckInPulseQuestions;
use App\Support\CheckIns\CheckInWorkflow;
use App\Support\DataExport\DataExportCatalogue;
use App\Support\Ml\AttritionRiskAssessor;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

/*
| The quarterly questions (ADR 0115): once a quarter the check-in also asks the eight
| questions the attrition model reads. Unlike the monthly six they are not kept from
| HR — the person is told so first — and every one may be skipped.
*/

/** A signed-in employee who may answer their own check-in, on the web and the phone. */
function quarterlyStaff(): array
{
    $user = actingAsUserWith(['check-ins.respond']);
    $employee = Employee::factory()->create(['user_id' => $user->id, 'employment_status' => 'active']);
    Sanctum::actingAs($user);

    return [$user, $employee];
}

/** This month's six answers. */
function monthAnswers(): array
{
    return ['mood' => 3, 'satisfaction' => 3, 'energy' => 3, 'enthusiasm' => 3, 'immersion' => 3, 'leave_thoughts' => 2];
}

/** A full set of quarterly answers, each overridable; null is "skipped". */
function pulseAnswers(array $overrides = []): array
{
    return [
        'job_security' => 1, 'work_life_balance' => 1, 'exhaustion' => 2, 'physical_stress' => 0,
        'commitment' => 2, 'deserved_promotion' => 0, 'environment_satisfaction' => 1, 'training_useful' => 1,
        ...$overrides,
    ];
}

test('they are the attrition model\'s quarterly inputs, each coded from zero', function () {
    $recorded = AttritionRiskAssessor::RECORDED_FEATURES;

    expect(CheckInPulseQuestions::keys())->toBe(array_values(array_diff(AttritionRiskAssessor::KEY_FEATURES, $recorded)));

    foreach (CheckInPulseQuestions::all() as $question) {
        expect(array_column($question['options'], 'value'))->toBe(range(0, $question['max']));
    }
});

test('the check-in asks them, with what the person is told, until the quarter has answers', function () {
    [, $employee] = quarterlyStaff();

    $this->get(route('check-ins.me'))->assertInertia(fn (Assert $page) => $page
        ->where('overview.pulse.ask', true)
        ->where('overview.pulse.current', null)
        ->where('overview.pulse.notice', CheckInPulseQuestions::NOTICE)
        ->where('overview.pulse.quarter', CheckInPeriod::quarter()->toDateString())
        ->has('overview.pulse.questions', 8));

    $this->post(route('check-ins.store'), [...monthAnswers(), 'pulse' => pulseAnswers()])->assertRedirect();

    $pulse = CheckInPulse::sole();
    expect($pulse->employee_id)->toBe($employee->id)
        ->and($pulse->quarter->toDateString())->toBe(CheckInPeriod::quarter()->toDateString())
        ->and($pulse->period->toDateString())->toBe(CheckInPeriod::current()->toDateString())
        ->and($pulse->answered())->toBe(pulseAnswers());
});

test('a check-in without them is saved as ever, and asks again next time', function () {
    quarterlyStaff();

    $this->post(route('check-ins.store'), monthAnswers())->assertRedirect();

    expect(CheckIn::count())->toBe(1)
        ->and(CheckInPulse::count())->toBe(0);
    $this->get(route('check-ins.me'))->assertInertia(fn (Assert $page) => $page->where('overview.pulse.ask', true));
});

test('any question may be skipped, and skipping all of them is "not this quarter"', function () {
    quarterlyStaff();

    $this->post(route('check-ins.store'), [...monthAnswers(), 'pulse' => pulseAnswers(['commitment' => null, 'exhaustion' => null])]);
    expect(CheckInPulse::sole()->answered())->not->toHaveKeys(['commitment', 'exhaustion'])->toHaveCount(6);

    CheckInPulse::query()->delete();
    $this->post(route('check-ins.store'), [...monthAnswers(), 'pulse' => array_fill_keys(CheckInPulseQuestions::keys(), null)]);

    expect(CheckInPulse::sole()->answered())->toBe([]);
});

test('each answer is held to its own scale', function () {
    quarterlyStaff();

    $this->post(route('check-ins.store'), [...monthAnswers(), 'pulse' => pulseAnswers(['job_security' => 2, 'exhaustion' => -1])])
        ->assertSessionHasErrors(['pulse.job_security', 'pulse.exhaustion']);

    expect(CheckIn::count())->toBe(0)->and(CheckInPulse::count())->toBe(0);
});

test('they change with the month\'s check-in they were given with, and never after', function () {
    [, $employee] = quarterlyStaff();
    $this->travelTo(CheckInPeriod::quarter()->addDays(10)->setTime(10, 0));

    $this->post(route('check-ins.store'), [...monthAnswers(), 'pulse' => pulseAnswers(['exhaustion' => 2])]);
    $this->post(route('check-ins.store'), [...monthAnswers(), 'pulse' => pulseAnswers(['exhaustion' => 0])]);
    expect(CheckInPulse::sole()->exhaustion)->toBe(0);

    // A later month of the same quarter: answered already, so not asked, and a set sent
    // anyway (an app that asked before) changes nothing.
    $this->travelTo(CheckInPeriod::quarter()->addMonthsNoOverflow(1)->addDays(3)->setTime(10, 0));
    expect(app(CheckInWorkflow::class)->pulseAsked($employee))->toBeFalse();
    $this->post(route('check-ins.store'), [...monthAnswers(), 'pulse' => pulseAnswers(['exhaustion' => 2])]);

    expect(CheckInPulse::sole()->exhaustion)->toBe(0)
        ->and(CheckIn::count())->toBe(2);

    // The next quarter asks again.
    $this->travelTo(CheckInPeriod::quarter()->addMonthsNoOverflow(3)->addDays(1)->setTime(10, 0));
    expect(app(CheckInWorkflow::class)->pulseAsked($employee))->toBeTrue();
});

test('a workspace that does not ask them neither asks nor stores them', function () {
    [, $employee] = quarterlyStaff();
    testOrganization()->update(['check_in_pulse_enabled' => false]);

    $this->get(route('check-ins.me'))->assertInertia(fn (Assert $page) => $page
        ->where('overview.pulse.enabled', false)
        ->where('overview.pulse.ask', false));
    $this->post(route('check-ins.store'), [...monthAnswers(), 'pulse' => pulseAnswers()]);

    expect(CheckIn::count())->toBe(1)->and(CheckInPulse::count())->toBe(0);
});

test('HR turns them on and off on their own, and the change is logged', function () {
    actingAsUserWith(['check-ins.view', 'check-ins.manage']);

    $this->post(route('check-ins.settings'), ['check_in_pulse_enabled' => false])->assertRedirect();
    assertToast('success', 'The quarterly questions turned off');

    expect(testOrganization()->refresh()->check_in_pulse_enabled)->toBeFalse()
        ->and(testOrganization()->check_ins_enabled)->toBeTrue()
        ->and(ActivityLog::query()->where('log_name', 'check-ins')->where('description', 'Turned the quarterly questions off')->exists())->toBeTrue();

    $this->post(route('check-ins.settings'), [])->assertSessionHasErrors(['check_ins_enabled', 'check_in_pulse_enabled']);
});

test('answering is not activity-logged, and the data export never carries the answers', function () {
    quarterlyStaff();
    $this->post(route('check-ins.store'), [...monthAnswers(), 'pulse' => pulseAnswers()]);

    expect(ActivityLog::query()->where('log_name', 'check-ins')->count())->toBe(0)
        ->and(DataExportCatalogue::EXCLUDED)->toHaveKey('check_in_pulses');
});

test('the app reads them in the overview and saves them with the check-in', function () {
    quarterlyStaff();

    $this->getJson(route('api.check-ins.show'))
        ->assertOk()
        ->assertJsonPath('data.pulse.ask', true)
        ->assertJsonPath('data.pulse.questions.0.key', 'job_security');

    $this->postJson(route('api.check-ins.store'), [...monthAnswers(), 'pulse' => pulseAnswers()])->assertCreated();

    expect(CheckInPulse::sole()->answered())->toBe(pulseAnswers());
    $this->getJson(route('api.check-ins.show'))
        ->assertJsonPath('data.pulse.ask', true) // given with this month's: still changeable
        ->assertJsonPath('data.pulse.current.answered', 8);
});
