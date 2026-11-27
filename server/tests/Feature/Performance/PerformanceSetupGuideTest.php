<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ActivityLog;
use App\Models\KpiCriterion;
use App\Models\RatingScale;
use App\Models\ReviewTemplate;
use App\Support\Performance\PerformanceLibrary;
use Inertia\Testing\AssertableInertia as Assert;

/*
| The guided performance setup (ADR 0110): the starter library — ready-made
| rating scales, criteria and frameworks — taken from Performance Management or
| Company Setup without leaving the page, and the setup itself carried to
| Performance Management only when the guide asks for it.
*/

/** A partial reload of Performance Management asking only for `setup`. */
function performanceSetupReload(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'performance/index',
        'X-Inertia-Partial-Data' => 'setup',
    ];
}

// ── Scales ──────────────────────────────────────────────────────────────────

test('ready-made rating scales are added once, logged, and the first becomes the default', function () {
    actingAsSuperAdmin();

    $this->from(route('performance.index'))
        ->post(route('setup.kpi.library.scales'), ['names' => ['5-point rating', 'Competency level']])
        ->assertRedirect(route('performance.index'));

    assertToast('success', '2 rating scales added.');

    $competency = RatingScale::where('name', 'Competency level')->first();

    expect(RatingScale::count())->toBe(2)
        ->and(RatingScale::where('name', '5-point rating')->first()->is_default)->toBeTrue()
        ->and($competency->type)->toBe('levels')
        ->and($competency->levels)->toHaveCount(5)
        ->and(ActivityLog::where('description', 'Added rating scale "Competency level" from the starter library')->exists())->toBeTrue();

    // Again: nothing new, and said so.
    $this->post(route('setup.kpi.library.scales'), ['names' => ['5-point rating']]);

    assertToast('info', 'already have');
    expect(RatingScale::count())->toBe(2);
});

test('only scales in the library can be taken', function () {
    actingAsSuperAdmin();

    $this->post(route('setup.kpi.library.scales'), ['names' => ['Made-up scale']])
        ->assertSessionHasErrors('names.0');

    $this->post(route('setup.kpi.library.scales'), ['names' => []])
        ->assertSessionHasErrors('names');

    expect(RatingScale::count())->toBe(0);
});

// ── Criteria ────────────────────────────────────────────────────────────────

test('ready-made criteria arrive with the scales they are rated on, and an existing one is left alone', function () {
    actingAsSuperAdmin();
    KpiCriterion::factory()->create(['name' => 'Communication', 'description' => 'Our own words.']);

    $this->post(route('setup.kpi.library.criteria'), ['keys' => ['goal_attainment', 'communication']])
        ->assertSessionHasNoErrors();

    assertToast('success', 'Criterion added.');

    $goal = KpiCriterion::where('name', 'Goal attainment')->first();

    expect($goal)->not->toBeNull()
        ->and($goal->ratingScale->name)->toBe('Goal attainment (%)')
        ->and(KpiCriterion::where('name', 'Communication')->count())->toBe(1)
        ->and(KpiCriterion::where('name', 'Communication')->first()->description)->toBe('Our own words.');
});

test('only criteria in the library can be taken', function () {
    actingAsSuperAdmin();

    $this->post(route('setup.kpi.library.criteria'), ['keys' => ['not_a_criterion']])
        ->assertSessionHasErrors('keys.0');
});

// ── Frameworks ──────────────────────────────────────────────────────────────

test('a ready-made framework is taken whole, under its own name or another', function () {
    actingAsSuperAdmin();

    $this->from(route('setup.kpi.index'))
        ->post(route('setup.kpi.library.frameworks'), ['blueprint' => 'balanced'])
        ->assertRedirect(route('setup.kpi.index'));

    assertToast('success', '"Balanced Appraisal" is ready');

    $balanced = ReviewTemplate::where('name', 'Balanced Appraisal')->first();

    expect($balanced->is_default)->toBeTrue()
        ->and($balanced->items)->toHaveCount(7)
        ->and($balanced->items->every(fn ($item) => $item->kpi_criterion_id !== null))->toBeTrue()
        ->and(KpiCriterion::count())->toBe(7)
        ->and(ActivityLog::where('description', 'Created appraisal framework "Balanced Appraisal" from the ready-made "Balanced Appraisal"')->exists())->toBeTrue();

    // A second, renamed copy reuses the catalogue rather than duplicating it.
    $this->post(route('setup.kpi.library.frameworks'), ['blueprint' => 'balanced', 'name' => 'Sales Review']);

    expect(ReviewTemplate::where('name', 'Sales Review')->first()->is_default)->toBeFalse()
        ->and(KpiCriterion::count())->toBe(7);
});

test('an unknown ready-made framework is refused', function () {
    actingAsSuperAdmin();

    $this->post(route('setup.kpi.library.frameworks'), ['blueprint' => 'nope'])
        ->assertSessionHasErrors('blueprint');

    expect(ReviewTemplate::count())->toBe(0);
});

test('taking from the library needs setup.kpi.manage', function () {
    actingAsUserWith(['setup.kpi.view', 'performance.view']);

    $this->post(route('setup.kpi.library.scales'), ['names' => ['5-point rating']])->assertForbidden();
    $this->post(route('setup.kpi.library.criteria'), ['keys' => ['communication']])->assertForbidden();
    $this->post(route('setup.kpi.library.frameworks'), ['blueprint' => 'balanced'])->assertForbidden();
});

// ── What the screens carry ──────────────────────────────────────────────────

test('the performance framework screen carries the library, marking what the company has', function () {
    actingAsSuperAdmin();
    RatingScale::factory()->create(['name' => '5-point rating']);

    $this->get(route('setup.kpi.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('library.scales', count(PerformanceLibrary::forClient()['scales']))
            ->where('library.scales.0.name', '5-point rating')
            ->where('library.scales.0.installed', true)
            ->where('library.scales.1.installed', false)
            ->where('library.frameworks.0.key', 'balanced')
            ->has('library.frameworks.0.items', 7)
            ->where('library.criteria.0.scale_descriptor', '0–100%'));
});

test('performance management carries the setup only when the guide asks for it', function () {
    actingAsSuperAdmin();
    RatingScale::factory()->create();

    $this->get(route('performance.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('setup')
            ->where('can.viewSetup', true)
            ->where('can.manageSetup', true));

    $this->get(route('performance.index'), performanceSetupReload())
        ->assertOk()
        ->assertJsonPath('props.setup.can.manage', true)
        ->assertJsonCount(1, 'props.setup.scales')
        ->assertJsonPath('props.setup.library.frameworks.0.key', 'balanced')
        ->assertJsonMissingPath('props.evaluations');
});

test('someone without the setup permission gets no setup', function () {
    actingAsUserWith(['performance.view', 'performance.manage']);

    $this->get(route('performance.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.viewSetup', false)
            ->where('can.manageSetup', false));

    $this->get(route('performance.index'), performanceSetupReload())
        ->assertOk()
        ->assertJsonPath('props.setup', null);
});

test('the wizard still offers the same ready-made frameworks and criteria', function () {
    expect(PerformanceLibrary::frameworks())->toHaveCount(3)
        ->and(PerformanceLibrary::frameworks()[0]['items'][0])->toHaveKeys(['criterion', 'section', 'weight', 'name', 'description', 'scale'])
        ->and(collect(PerformanceLibrary::criteria())->pluck('key'))->toContain('goal_attainment', 'communication');
});
