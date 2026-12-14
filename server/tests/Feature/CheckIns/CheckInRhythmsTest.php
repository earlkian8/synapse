<?php

use App\Models\ActivityLog;
use App\Models\CheckIn;
use App\Models\CheckInPulse;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Support\CheckIns\CheckInException;
use App\Support\CheckIns\CheckInReminders;
use App\Support\CheckIns\CheckInResults;
use App\Support\CheckIns\CheckInRhythm;
use App\Support\CheckIns\CheckInWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

/*
| Check-ins on the company's own rhythm (ADR 0120): every day, week, two weeks, month
| or quarter. Six questions at most once a month — a shorter rhythm asks the mood
| alone the rest of the time — a daily one only on working days, results read over
| a window with each person counted once, and reminders that never nag.
*/

/** Travel to a morning on the organisation's clock (Manila). 2026-12-14 is a Monday. */
function rhythmDay(string $date): void
{
    test()->travelTo(CarbonImmutable::parse("{$date} 09:00", 'Asia/Manila'));
}

function useRhythm(string $rhythm): void
{
    testOrganization()->update(['check_in_rhythm' => $rhythm]);
}

/** A signed-in employee who may answer their own check-in. */
function rhythmStaff(): array
{
    $user = actingAsUserWith(['check-ins.respond']);
    $employee = Employee::factory()->create(['user_id' => $user->id, 'employment_status' => 'active']);

    return [$user, $employee];
}

function rhythmAnswers(array $overrides = []): array
{
    return ['mood' => 4, 'satisfaction' => 4, 'energy' => 5, 'enthusiasm' => 4, 'immersion' => 3, 'leave_thoughts' => 2, ...$overrides];
}

/** A check-in written straight to the table, for the results. */
function rhythmCheckIn(Employee $employee, string $rhythm, string $period, bool $full, int $mood = 3, int $leaveThoughts = 2): void
{
    CheckIn::create([
        'employee_id' => $employee->id, 'department_id' => $employee->department_id,
        'period' => $period, 'rhythm' => $rhythm, 'full' => $full,
        ...($full ? rhythmAnswers(['mood' => $mood, 'leave_thoughts' => $leaveThoughts]) : ['mood' => $mood]),
        'submitted_at' => now(),
    ]);
}

/** `$count` active people of `$department`. */
function rhythmTeam(?Department $department, int $count): array
{
    testOrganization();

    return Employee::factory()->count($count)->create(['department_id' => $department?->id, 'employment_status' => 'active'])->all();
}

// ── How each rhythm divides the calendar ────────────────────────────────────

test('each rhythm names its periods by their first day, and says them plainly', function () {
    $wednesday = CarbonImmutable::parse('2026-12-16');

    expect(collect(CheckInRhythm::ALL)->mapWithKeys(fn ($r) => [$r => CheckInRhythm::startOf($r, $wednesday)->toDateString()])->all())
        ->toBe([
            'daily' => '2026-12-16',
            'weekly' => '2026-12-14',
            'fortnightly' => '2026-12-14',
            'monthly' => '2026-12-01',
            'quarterly' => '2026-10-01',
        ])
        ->and(CheckInRhythm::label('daily', $wednesday))->toBe('Wednesday, 16 December 2026')
        ->and(CheckInRhythm::label('weekly', CarbonImmutable::parse('2026-12-14')))->toBe('Week of 14 December 2026')
        ->and(CheckInRhythm::label('fortnightly', CarbonImmutable::parse('2026-12-14')))->toBe('14–27 December 2026')
        ->and(CheckInRhythm::label('fortnightly', CarbonImmutable::parse('2026-12-28')))->toBe('28 December 2026 – 10 January 2027')
        ->and(CheckInRhythm::label('quarterly', CarbonImmutable::parse('2026-10-01')))->toBe('October–December 2026');

    // Two weeks always pair the same Mondays, wherever in them you ask.
    expect(CheckInRhythm::startOf('fortnightly', CarbonImmutable::parse('2026-12-27'))->toDateString())->toBe('2026-12-14')
        ->and(CheckInRhythm::startOf('fortnightly', CarbonImmutable::parse('2026-12-28'))->toDateString())->toBe('2026-12-28');
});

// ── HR's setting ────────────────────────────────────────────────────────────

test('HR sets how often, the change is logged, and only check-ins.manage may', function () {
    rhythmDay('2026-12-16');
    actingAsUserWith(['check-ins.view', 'check-ins.manage']);

    $this->post(route('check-ins.settings'), ['check_in_rhythm' => 'weekly'])->assertRedirect();
    assertToast('success', 'Check-ins are now weekly. The check-in for Week of 14 December 2026 is open.');
    expect(testOrganization()->refresh()->check_in_rhythm)->toBe('weekly')
        ->and(ActivityLog::query()->where('log_name', 'check-ins')->sole()->description)->toBe('Set check-ins to weekly');

    $this->post(route('check-ins.settings'), ['check_in_rhythm' => 'hourly'])->assertSessionHasErrors('check_in_rhythm');

    actingAsUserWith(['check-ins.view']);
    $this->post(route('check-ins.settings'), ['check_in_rhythm' => 'daily'])->assertForbidden();
});

test('a new workspace checks in monthly, asking all six every time', function () {
    rhythmDay('2026-12-16');
    [, $employee] = rhythmStaff();
    $workflow = app(CheckInWorkflow::class);

    expect(testOrganization()->check_in_rhythm)->toBe('monthly')
        ->and($workflow->asksEverything($employee))->toBeTrue()
        ->and($workflow->overview($employee))->toMatchArray(['rhythm' => 'monthly', 'period' => '2026-12-01', 'full' => true, 'period_noun' => 'this month']);
});

// ── Six questions at most once a month ──────────────────────────────────────

test('weekly: the first check-in of the month asks all six, the rest the mood alone', function () {
    rhythmDay('2026-12-07');
    useRhythm('weekly');
    [, $employee] = rhythmStaff();

    $this->getJson('/api/check-ins')->assertJsonPath('data.full', true)->assertJsonCount(6, 'data.questions')
        ->assertJsonPath('data.questions.0.prompt', 'How have you felt at work this week?')
        ->assertJsonPath('data.questions.2.lead', 'Over the past month, how often did you feel this way?');
    $this->post(route('check-ins.store'), rhythmAnswers())->assertRedirect();

    rhythmDay('2026-12-14');
    $this->getJson('/api/check-ins')->assertJsonPath('data.full', false)->assertJsonCount(1, 'data.questions')
        ->assertJsonCount(6, 'data.all_questions')
        ->assertJsonPath('data.pulse.ask', false);
    // An older app sends all six: only the mood is kept.
    $this->post(route('check-ins.store'), rhythmAnswers(['mood' => 2]))->assertRedirect();
    // A quick check-in needs nothing but the mood.
    rhythmDay('2026-12-21');
    $this->post(route('check-ins.store'), ['mood' => 5])->assertRedirect();

    $rows = CheckIn::query()->orderBy('period')->get();
    expect($rows->pluck('period')->map->toDateString()->all())->toBe(['2026-12-07', '2026-12-14', '2026-12-21'])
        ->and($rows->pluck('full')->all())->toBe([true, false, false])
        ->and($rows[1]->only(['mood', 'satisfaction', 'leave_thoughts']))->toBe(['mood' => 2, 'satisfaction' => null, 'leave_thoughts' => null])
        ->and($rows[1]->engagement())->toBeNull()
        ->and($rows->pluck('rhythm')->unique()->all())->toBe(['weekly']);

    // A new month asks all six again; the mood alone is refused.
    rhythmDay('2027-01-04');
    $this->post(route('check-ins.store'), ['mood' => 3])->assertSessionHasErrors(['satisfaction', 'leave_thoughts']);
    expect(app(CheckInWorkflow::class)->asksEverything($employee))->toBeTrue();
});

test('a week belongs to the month it starts in', function () {
    // Monday 30 November: the week is November's, so December's six are still to come.
    rhythmDay('2026-11-30');
    useRhythm('weekly');
    [, $employee] = rhythmStaff();
    rhythmCheckIn($employee, 'weekly', '2026-11-02', full: true);

    expect(app(CheckInWorkflow::class)->asksEverything($employee))->toBeFalse();

    rhythmDay('2026-12-07');
    expect(app(CheckInWorkflow::class)->asksEverything($employee))->toBeTrue();
});

test('answering again in the same period changes it, and a quick one stays quick', function () {
    rhythmDay('2026-12-14');
    useRhythm('daily');
    [, $employee] = rhythmStaff();
    rhythmCheckIn($employee, 'daily', '2026-12-01', full: true);

    app(CheckInWorkflow::class)->submit($employee, ['mood' => 2]);
    app(CheckInWorkflow::class)->submit($employee, ['mood' => 4, 'note' => 'Better by lunch']);

    $today = CheckIn::query()->whereDate('period', '2026-12-14')->sole();
    expect($today->mood)->toBe(4)->and($today->full)->toBeFalse()->and($today->note)->toBe('Better by lunch');
});

test('changing the rhythm mid-month keeps what was answered, and opens the new period', function () {
    rhythmDay('2026-12-03');
    [, $employee] = rhythmStaff();
    app(CheckInWorkflow::class)->submit($employee, rhythmAnswers());

    rhythmDay('2026-12-14');
    useRhythm('weekly');
    $workflow = app(CheckInWorkflow::class);

    // December's six were given with the monthly check-in: this week asks the mood.
    expect($workflow->due($employee))->toBeTrue()
        ->and($workflow->asksEverything($employee))->toBeFalse();

    $workflow->submit($employee, ['mood' => 3]);
    expect(CheckIn::query()->orderBy('period')->get(['rhythm', 'period'])->map(fn ($c) => $c->rhythm.' '.$c->period->toDateString())->all())
        ->toBe(['monthly 2026-12-01', 'weekly 2026-12-14']);
});

test('the quarterly questions come only with a full check-in', function () {
    rhythmDay('2026-12-07');
    useRhythm('weekly');
    [, $employee] = rhythmStaff();
    rhythmCheckIn($employee, 'weekly', '2026-12-07', full: true);

    rhythmDay('2026-12-14');
    $pulse = ['job_security' => 1, 'work_life_balance' => 2, 'exhaustion' => 0, 'physical_stress' => 0, 'commitment' => 2, 'deserved_promotion' => 1, 'environment_satisfaction' => 2, 'training_useful' => 1];

    expect(app(CheckInWorkflow::class)->pulseAsked($employee))->toBeFalse();
    app(CheckInWorkflow::class)->submit($employee, ['mood' => 4, 'pulse' => $pulse]);
    expect(CheckInPulse::count())->toBe(0);
});

// ── Daily: working days only ────────────────────────────────────────────────

test('daily: a rest day, a holiday or a day of leave asks nothing and misses nothing', function () {
    useRhythm('daily');
    [, $employee] = rhythmStaff();
    $workflow = app(CheckInWorkflow::class);

    // No schedule anywhere: Monday to Friday. Saturday is a rest day.
    rhythmDay('2026-12-19');
    expect($workflow->due($employee))->toBeFalse()
        ->and($workflow->overview($employee))->toMatchArray(['off' => 'rest_day', 'off_label' => 'your rest day']);
    expect(fn () => $workflow->submit($employee, ['mood' => 3]))
        ->toThrow(CheckInException::class, 'Today is your rest day, so there is no check-in. The next one opens on your next working day.');

    Holiday::factory()->create(['name' => 'Founders Day', 'date' => '2026-12-16', 'type' => 'regular', 'is_recurring' => false]);
    rhythmDay('2026-12-16');
    expect($workflow->offToday($employee))->toBe('holiday');

    LeaveRequest::factory()->create(['employee_id' => $employee->id, 'status' => 'approved', 'start_date' => '2026-12-17', 'end_date' => '2026-12-17', 'is_half_day' => false]);
    LeaveRequest::factory()->create(['employee_id' => $employee->id, 'status' => 'approved', 'start_date' => '2026-12-18', 'end_date' => '2026-12-18', 'is_half_day' => true]);
    rhythmDay('2026-12-17');
    expect($workflow->offToday($employee))->toBe('leave');
    // Half a day of leave is still a day at work.
    rhythmDay('2026-12-18');
    expect($workflow->due($employee))->toBeTrue();
});

test('daily: the strip is four weeks of days, rest days apart from the ones missed', function () {
    rhythmDay('2026-12-16');
    useRhythm('daily');
    [, $employee] = rhythmStaff();
    rhythmCheckIn($employee, 'daily', '2026-12-14', full: true, mood: 5);

    $overview = app(CheckInWorkflow::class)->overview($employee);
    $slots = collect($overview['slots'])->keyBy('period');

    expect($overview['slots'])->toHaveCount(28)
        ->and($overview['slots'][0]['period'])->toBe('2026-11-23')
        ->and($overview['strip_label'])->toBe('Your last four weeks')
        ->and($slots['2026-12-14'])->toMatchArray(['status' => 'answered', 'mood' => 5, 'label' => '14'])
        ->and($slots['2026-12-15']['status'])->toBe('missed')
        ->and($slots['2026-12-13']['status'])->toBe('off')
        ->and($slots['2026-12-16']['status'])->toBe('open')
        ->and($slots['2026-12-17']['status'])->toBe('upcoming');
});

// ── Results: a window, each person once ─────────────────────────────────────

test('one person checking in every day is one person, not a group of five', function () {
    rhythmDay('2026-12-18');
    useRhythm('daily');
    [$keen] = rhythmTeam(null, 1);
    foreach (['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18'] as $day) {
        rhythmCheckIn($keen, 'daily', $day, full: false, mood: 1);
    }
    foreach (rhythmTeam(null, 3) as $person) {
        rhythmCheckIn($person, 'daily', '2026-12-15', full: false, mood: 5);
    }

    $week = app(CheckInResults::class)->period(CarbonImmutable::parse('2026-12-14'), 'weekly');
    expect($week['company'])->toMatchArray(['answers' => 4, 'shown' => false]);

    // A fifth person: shown, and the keen one's five days weigh as one person.
    rhythmCheckIn(rhythmTeam(null, 1)[0], 'daily', '2026-12-16', full: false, mood: 5);
    $week = app(CheckInResults::class)->period(CarbonImmutable::parse('2026-12-14'), 'weekly');
    expect($week['company'])->toMatchArray(['answers' => 5, 'shown' => true, 'mood' => 4.2, 'moods' => [1, 0, 0, 0, 4]]);
});

test('a week can show the mood without the five measures, and a month shows both', function () {
    rhythmDay('2026-12-18');
    useRhythm('weekly');
    $people = rhythmTeam(null, 6);
    foreach ($people as $i => $person) {
        rhythmCheckIn($person, 'weekly', '2026-12-07', full: true, mood: 4, leaveThoughts: $i < 3 ? 4 : 1);
        rhythmCheckIn($person, 'weekly', '2026-12-14', full: false, mood: 2);
    }

    $week = app(CheckInResults::class)->period(CarbonImmutable::parse('2026-12-14'), 'weekly');
    expect($week['company'])->toMatchArray(['answers' => 6, 'shown' => true, 'mood' => 2.0, 'full_answers' => 0, 'full_shown' => false])
        ->and($week['company'])->not->toHaveKey('engagement');

    $month = app(CheckInResults::class)->period(CarbonImmutable::parse('2026-12-01'), 'monthly');
    expect($month['company'])->toMatchArray(['answers' => 6, 'mood' => 3.0, 'full_answers' => 6, 'full_shown' => true, 'leave_share' => 0.5, 'satisfaction' => 4.0]);
});

test('a team whose five measures are too few is pooled too, so none can be subtracted', function () {
    rhythmDay('2026-12-18');
    useRhythm('weekly');
    $sales = Department::factory()->create(['name' => 'Sales']);
    $ops = Department::factory()->create(['name' => 'Operations']);
    foreach (rhythmTeam($sales, 6) as $person) {
        rhythmCheckIn($person, 'weekly', '2026-12-14', full: true, mood: 4);
    }
    foreach (rhythmTeam($ops, 5) as $i => $person) {
        rhythmCheckIn($person, 'weekly', '2026-12-14', full: $i < 3, mood: 2);
    }

    $week = app(CheckInResults::class)->period(CarbonImmutable::parse('2026-12-14'), 'weekly');
    $byName = collect($week['departments'])->keyBy('name');

    // Both show their mood. Operations' three full answers alone would be the company
    // minus Sales, so Sales' five measures join them in the pool.
    expect($byName->keys()->sort()->values()->all())->toBe(['Operations', 'Sales'])
        ->and($byName['Operations'])->toMatchArray(['shown' => true, 'full_answers' => 3, 'full_shown' => false])
        ->and($byName['Sales'])->toMatchArray(['shown' => true, 'full_answers' => 6, 'full_shown' => false])
        ->and($byName['Sales'])->not->toHaveKey('engagement')
        ->and($week['others'])->toMatchArray(['answers' => 0, 'full_answers' => 9, 'full_shown' => true, 'teams' => 2])
        ->and($week['company'])->toMatchArray(['full_answers' => 9, 'full_shown' => true]);
});

test('the attrition model still reads a month of each team, whatever the rhythm', function () {
    rhythmDay('2026-12-18');
    useRhythm('daily');
    $sales = Department::factory()->create();
    foreach (rhythmTeam($sales, 5) as $person) {
        rhythmCheckIn($person, 'daily', '2026-12-01', full: true, mood: 4, leaveThoughts: 5);
        rhythmCheckIn($person, 'daily', '2026-12-15', full: false, mood: 2);
    }

    expect(app(CheckInResults::class)->teamClimate()[$sales->id])
        ->toMatchArray(['period' => '2026-12-01', 'mood' => 3.0, 'leave_share' => 1.0, 'answers' => 5]);
});

test('the results page reads the windows the rhythm allows, the month by default', function () {
    rhythmDay('2026-12-16');
    useRhythm('weekly');
    actingAsUserWith(['check-ins.view']);

    $this->get(route('check-ins.results'))->assertInertia(fn (Assert $page) => $page
        ->where('rhythm', 'weekly')
        ->where('window', 'monthly')
        ->where('windows', [['value' => 'weekly', 'label' => 'Week'], ['value' => 'monthly', 'label' => 'Month'], ['value' => 'quarterly', 'label' => 'Quarter']])
        ->where('results.period', '2026-12-01')
        ->has('trend', 12)
        ->has('rhythms', 5));

    $this->get(route('check-ins.results', ['window' => 'weekly', 'period' => '2026-12-09']))->assertInertia(fn (Assert $page) => $page
        ->where('window', 'weekly')
        ->where('results.period', '2026-12-07')
        ->where('results.period_label', 'Week of 7 December 2026')
        ->where('trend.11.short_label', '14 Dec'));

    // A day is shorter than a weekly check-in: the default instead.
    $this->get(route('check-ins.results', ['window' => 'daily']))->assertInertia(fn (Assert $page) => $page->where('window', 'monthly'));
});

// ── Reminders ───────────────────────────────────────────────────────────────

/** Someone who may answer, signed in or not. */
function rhythmRespondent(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->attach(makeRole('checker-'.uniqid(), ['check-ins.respond']));
    Employee::factory()->create(['user_id' => $user->id, 'employment_status' => 'active']);

    return $user;
}

test('weekly: one note on Monday, none the rest of the week', function () {
    Notification::fake();
    rhythmDay('2026-12-14');
    useRhythm('weekly');
    $user = rhythmRespondent();
    rhythmCheckIn($user->employee()->first(), 'weekly', '2026-12-07', full: true);

    expect(app(CheckInReminders::class)->sendDue())->toBe(1);
    Notification::assertSentTo($user, SystemNotification::class, fn (SystemNotification $n): bool => $n->title === 'This week’s check-in is open'
        && str_starts_with($n->body, 'One question: how work is going.'));

    rhythmDay('2026-12-17');
    expect(app(CheckInReminders::class)->sendDue())->toBe(0);
});

test('daily sends no notifications at all; two weeks and a quarter each send two', function () {
    Notification::fake();
    useRhythm('daily');
    rhythmRespondent();
    rhythmDay('2026-12-14');
    expect(app(CheckInReminders::class)->sendDue())->toBe(0);

    useRhythm('fortnightly');
    expect(app(CheckInReminders::class)->sendDue())->toBe(1);
    rhythmDay('2026-12-23');
    expect(app(CheckInReminders::class)->sendDue())->toBe(1);
    rhythmDay('2026-12-24');
    expect(app(CheckInReminders::class)->sendDue())->toBe(0);

    useRhythm('quarterly');
    rhythmDay('2027-01-01');
    expect(app(CheckInReminders::class)->sendDue())->toBe(1);
    rhythmDay('2027-03-01');
    expect(app(CheckInReminders::class)->sendDue())->toBe(1);
    rhythmDay('2027-02-01');
    expect(app(CheckInReminders::class)->sendDue())->toBe(0);
});

// ── The app ─────────────────────────────────────────────────────────────────

test('the app is told how to ask on Home, and a quick check-in is one tap', function () {
    rhythmDay('2026-12-14');
    useRhythm('weekly');
    [$user, $employee] = rhythmStaff();
    rhythmCheckIn($employee, 'weekly', '2026-12-07', full: true);
    Sanctum::actingAs($user);

    $this->getJson('/api/me')->assertOk()
        ->assertJsonPath('user.check_in_due', true)
        ->assertJsonPath('user.check_in.quick', true)
        ->assertJsonPath('user.check_in.prompt', 'How’s your week going?');

    $this->postJson('/api/check-ins', ['mood' => 4])->assertCreated()
        ->assertJsonPath('data.full', false)
        ->assertJsonPath('data.engagement', null)
        ->assertJsonPath('data.period_label', 'Week of 14 December 2026');

    $this->getJson('/api/me')->assertJsonPath('user.check_in_due', false)->assertJsonPath('user.check_in', null);
    // What an older app reads stays whole: its history holds full check-ins only.
    $this->getJson('/api/check-ins')->assertJsonCount(1, 'data.history')->assertJsonCount(2, 'data.entries');
});
