<?php

use App\Models\ActivityLog;
use App\Models\Applicant;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Organization;
use App\Models\RecruitmentPipeline;
use App\Models\RecruitmentPipelineStage;
use App\Notifications\CandidateStageNotification;
use App\Services\Assistant\Modules\RecruitmentModule;
use App\Support\Recruitment\CandidateEmails;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

/*
| Candidates are emailed as they move through a pipeline (ADR 0109). These tests
| pin down every switch — the stage, the posting, the move itself, a missing
| address, a step back — every way a move happens (board, modal, interview
| booking, hire, careers page, assistant), and that a mail outage never undoes
| the move. See App\Support\Recruitment\CandidateEmails.
*/

beforeEach(function () {
    Notification::fake();
});

/** An application on the standard pipeline, at the named stage, with an address. */
function candidateAt(string $stage, array $applicant = [], array $posting = []): JobApplication
{
    seedDefaultPipeline();

    return JobApplication::factory()->stage($stage)->create([
        'job_posting_id' => JobPosting::factory()->create(['title' => 'Backend Engineer', 'status' => 'open', ...$posting])->id,
        'applicant_id' => Applicant::factory()->create([
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.com',
            ...$applicant,
        ])->id,
    ]);
}

/** The pipeline stage of this application's posting with the given name. */
function stageNamed(JobApplication $application, string $name): RecruitmentPipelineStage
{
    return $application->jobPosting->pipeline->stages->firstWhere('name', $name);
}

/** The emails a candidate was sent, rendered as they would arrive. */
function candidateMail(string $email = 'jane@example.com'): array
{
    $sent = [];

    Notification::assertSentOnDemand(CandidateStageNotification::class, function (CandidateStageNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$sent): bool {
        if (array_key_first((array) $notifiable->routes['mail']) === $email) {
            $sent[] = $notification->toMail($notifiable);
        }

        return true;
    });

    return $sent;
}

/** No candidate was emailed (HR's own in-app notices may still go out). */
function assertNoCandidateMail(): void
{
    Notification::assertSentOnDemandTimes(CandidateStageNotification::class, 0);
}

/** Every line of a mail message as one string. */
function mailText(object $message): string
{
    return implode("\n", [$message->subject, $message->greeting, ...$message->introLines, ...$message->outroLines, $message->salutation]);
}

// ── Board & modal moves ─────────────────────────────────────────────────────

test('moving a candidate forward emails them and says so', function () {
    actingAsSuperAdmin();
    $application = candidateAt('applied');

    $this->patch(route('recruitment.applications.stage', $application), ['stage_id' => stageNamed($application, 'Screening')->id])
        ->assertSessionHasNoErrors();

    assertToast('success', 'We emailed the candidate.');

    $mail = candidateMail();
    expect($mail)->toHaveCount(1)
        ->and($mail[0]->subject)->toBe('Your application for Backend Engineer: Screening')
        ->and(mailText($mail[0]))->toContain('Hello Jane,')
        ->toContain('moved on to the Screening stage')
        ->and(ActivityLog::where('event', 'notified')->where('description', 'Emailed Jane Doe: moved to Screening')->exists())->toBeTrue();
});

test('the recruiter can move a candidate without emailing them', function () {
    actingAsSuperAdmin();
    $application = candidateAt('applied');

    $this->patch(route('recruitment.applications.stage', $application), [
        'stage_id' => stageNamed($application, 'Screening')->id,
        'notify_candidate' => false,
    ])->assertSessionHasNoErrors();

    assertNoCandidateMail();
    expect(session('inertia.flash_data.toast.message'))->not->toContain('emailed')
        ->and($application->fresh()->pipelineStage->name)->toBe('Screening');
});

test('a stage with emails off moves the candidate quietly', function () {
    actingAsSuperAdmin();
    $application = candidateAt('applied');
    stageNamed($application, 'Screening')->update(['notify_applicant' => false]);

    $this->patch(route('recruitment.applications.stage', $application), ['stage_id' => stageNamed($application, 'Screening')->id]);

    assertNoCandidateMail();
});

test('a posting with emails off never emails its candidates', function () {
    actingAsSuperAdmin();
    $application = candidateAt('applied', posting: ['notify_applicants' => false]);

    $this->patch(route('recruitment.applications.stage', $application), ['stage_id' => stageNamed($application, 'Screening')->id]);
    $this->patch(route('recruitment.applications.reject', $application), []);

    assertNoCandidateMail();
});

test('a candidate without an email address is moved without one', function () {
    actingAsSuperAdmin();
    $application = candidateAt('applied', ['email' => null]);

    $this->patch(route('recruitment.applications.stage', $application), ['stage_id' => stageNamed($application, 'Screening')->id])
        ->assertSessionHasNoErrors();

    assertNoCandidateMail();
    expect($application->fresh()->pipelineStage->name)->toBe('Screening');
});

test('a step back is a correction and is not emailed, but bringing back a rejected candidate is', function () {
    actingAsSuperAdmin();
    $application = candidateAt('interview');

    $this->patch(route('recruitment.applications.stage', $application), ['stage_id' => stageNamed($application, 'Screening')->id]);
    assertNoCandidateMail();

    $this->patch(route('recruitment.applications.reject', $application), ['notify_candidate' => false]);
    assertNoCandidateMail();

    $this->patch(route('recruitment.applications.stage', $application), ['stage_id' => stageNamed($application, 'Screening')->id]);
    expect(candidateMail())->toHaveCount(1);
});

test('rejecting emails a polite decline and never the reason', function () {
    actingAsSuperAdmin();
    $application = candidateAt('screening');

    $this->patch(route('recruitment.applications.reject', $application), ['reason' => 'Weak SQL, salary too high'])
        ->assertSessionHasNoErrors();

    assertToast('success', 'We emailed the candidate.');

    $mail = candidateMail();
    expect($mail)->toHaveCount(1)
        ->and($mail[0]->subject)->toBe('An update on your application for Backend Engineer')
        ->and(mailText($mail[0]))->toContain('not to move forward')
        ->not->toContain('Weak SQL')
        ->not->toContain('salary');
});

// ── Hire & interviews ───────────────────────────────────────────────────────

test('hiring emails the candidate once the hire commits', function () {
    actingAsSuperAdmin();
    $application = candidateAt('offer');

    $this->post(route('recruitment.applications.hire', $application), ['send_invitation' => false])
        ->assertSessionHasNoErrors();

    assertToast('success', 'We emailed them the news.');

    $mail = candidateMail();
    expect($mail)->toHaveCount(1)
        ->and($mail[0]->subject)->toContain('Congratulations')
        ->and(mailText($mail[0]))->toContain("you've been selected for the Backend Engineer role");
});

test('a hire can hold the candidate email back', function () {
    actingAsSuperAdmin();
    $application = candidateAt('offer');

    $this->post(route('recruitment.applications.hire', $application), ['send_invitation' => false, 'notify_candidate' => false])
        ->assertSessionHasNoErrors();

    assertNoCandidateMail();
    expect($application->fresh()->hired_employee_id)->not->toBeNull();
});

test('booking an interview emails the candidate about the stage it moves them to', function () {
    actingAsSuperAdmin();
    $application = candidateAt('screening');

    $this->post(route('recruitment.interviews.store', $application), [
        'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i'),
        'mode' => 'online',
    ])->assertSessionHasNoErrors();

    expect(candidateMail())->toHaveCount(1)
        ->and(candidateMail()[0]->subject)->toBe('Your application for Backend Engineer: Interview');
});

// ── New applications ────────────────────────────────────────────────────────

test('the careers page confirms an application to the candidate', function () {
    $org = Organization::factory()->create(['slug' => 'acme', 'name' => 'Acme Corp', 'email' => 'jobs@acme.test']);
    $posting = JobPosting::factory()->for($org)->create(['status' => 'open', 'title' => 'Data Analyst', 'requires_resume' => false]);

    $this->post("/careers/acme/jobs/{$posting->hashid}/apply", [
        'first_name' => 'Ana',
        'last_name' => 'Reyes',
        'email' => 'ana@example.com',
    ])->assertSessionHasNoErrors();

    $mail = candidateMail('ana@example.com')[0];
    expect($mail->subject)->toBe('We received your application for Data Analyst')
        ->and($mail->from)->toBe([config('mail.from.address'), 'Acme Corp'])
        ->and($mail->replyTo)->toBe([['jobs@acme.test', 'Acme Corp']])
        ->and($mail->actionText)->toBe('View the role')
        ->and($mail->actionUrl)->toBe(route('careers.show', ['organization' => 'acme', 'jobPosting' => $posting->hashid]))
        ->and(mailText($mail))->toContain('the Data Analyst role at Acme Corp');
});

test('a recruiter-added candidate is told unless the recruiter says not yet', function () {
    actingAsSuperAdmin();
    seedDefaultPipeline();
    $posting = JobPosting::factory()->create(['status' => 'open']);

    $this->post(route('recruitment.applications.store', $posting), [
        'first_name' => 'Sourced', 'last_name' => 'One', 'email' => 'one@example.com', 'source' => 'referral',
    ])->assertSessionHasNoErrors();
    assertToast('success', 'We emailed the candidate.');

    $this->post(route('recruitment.applications.store', $posting), [
        'first_name' => 'Sourced', 'last_name' => 'Two', 'email' => 'two@example.com', 'source' => 'referral', 'notify_candidate' => false,
    ])->assertSessionHasNoErrors();

    expect(candidateMail('one@example.com'))->toHaveCount(1)
        ->and(candidateMail('two@example.com'))->toBeEmpty();
});

test('factories and seeders never email anybody', function () {
    actingAsSuperAdmin();
    candidateAt('screening');

    assertNoCandidateMail();
});

// ── Wording ─────────────────────────────────────────────────────────────────

test('a stage speaks in its own words, with the placeholders filled in', function () {
    actingAsSuperAdmin();
    $application = candidateAt('applied');
    stageNamed($application, 'Screening')->update([
        'applicant_message' => "Hi {first_name}, {company} would like a quick call about {job_title} ({stage}).\n\nPlease keep your phone nearby.",
    ]);

    $this->patch(route('recruitment.applications.stage', $application), ['stage_id' => stageNamed($application, 'Screening')->id]);

    $lines = candidateMail()[0]->introLines;
    $company = Organization::find($application->organization_id)->name;

    expect($lines)->toBe([
        "Hi Jane, {$company} would like a quick call about Backend Engineer (Screening).",
        'Please keep your phone nearby.',
    ]);
});

test('a name typed on the careers page cannot put a link in the company email', function () {
    actingAsSuperAdmin();
    $application = candidateAt('applied', ['first_name' => '[Claim prize](https://evil.test)']);

    $this->patch(route('recruitment.applications.stage', $application), ['stage_id' => stageNamed($application, 'Screening')->id]);

    $html = (string) candidateMail()[0]->render();

    expect($html)->not->toContain('href="https://evil.test"')
        ->toContain('[Claim prize](https://evil.test)');
});

test('emails can be paused for a batch of moves', function () {
    actingAsSuperAdmin();
    $application = candidateAt('applied');

    CandidateEmails::withoutSending(fn () => $application->moveTo(stageNamed($application, 'Screening')));

    assertNoCandidateMail();
    expect(CandidateEmails::skipReason($application->fresh(), stageNamed($application, 'Interview'), stageNamed($application, 'Screening')))->toBeNull();
});

// ── Failure ─────────────────────────────────────────────────────────────────

test('a mail outage never undoes the move', function () {
    actingAsSuperAdmin();
    $application = candidateAt('applied');

    $this->mock(Dispatcher::class)->shouldReceive('sendNow')->andThrow(new RuntimeException('SMTP is down'));

    $this->patch(route('recruitment.applications.stage', $application), ['stage_id' => stageNamed($application, 'Screening')->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($application->fresh()->pipelineStage->name)->toBe('Screening')
        ->and(session('inertia.flash_data.toast.message'))->not->toContain('emailed')
        ->and(ActivityLog::where('event', 'notified')->exists())->toBeFalse();
});

// ── Configuration ───────────────────────────────────────────────────────────

test('a pipeline saves each stage\'s email switch and message', function () {
    actingAsSuperAdmin();
    $pipeline = seedDefaultPipeline();
    $stages = $pipeline->stages;

    $this->post(route('setup.recruitment-pipelines.update', $pipeline), [
        'name' => $pipeline->name,
        'is_default' => true,
        'stages' => [
            ...$stages->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'kind' => $s->kind,
                'notify_applicant' => $s->name !== 'Offer',
                'applicant_message' => $s->name === 'Interview' ? '  We will call you, {first_name}.  ' : null,
            ])->all(),
            ['name' => 'Withdrawn', 'kind' => 'lost'],
        ],
    ])->assertSessionHasNoErrors();

    $saved = $pipeline->fresh()->stages->keyBy('name');

    expect($saved['Offer']->notify_applicant)->toBeFalse()
        ->and($saved['Screening']->notify_applicant)->toBeTrue()
        ->and($saved['Interview']->applicant_message)->toBe('We will call you, {first_name}.')
        // A new second lost stage starts quiet: "not moving forward" is the
        // wrong thing to tell somebody who withdrew.
        ->and($saved['Withdrawn']->notify_applicant)->toBeFalse()
        ->and($saved['Rejected']->notify_applicant)->toBeTrue();
});

test('a save that says nothing about emails keeps each stage\'s settings', function () {
    actingAsSuperAdmin();
    $pipeline = seedDefaultPipeline();
    $pipeline->stages->firstWhere('name', 'Offer')->update(['notify_applicant' => false, 'applicant_message' => 'Offer words']);

    $this->post(route('setup.recruitment-pipelines.update', $pipeline), [
        'name' => 'Renamed',
        'is_default' => true,
        'stages' => $pipeline->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'kind' => $s->kind])->all(),
    ])->assertSessionHasNoErrors();

    $offer = $pipeline->fresh()->stages->firstWhere('name', 'Offer');
    expect($offer->notify_applicant)->toBeFalse()
        ->and($offer->applicant_message)->toBe('Offer words');
});

test('a stage message is capped', function () {
    actingAsSuperAdmin();
    $pipeline = seedDefaultPipeline();

    $this->post(route('setup.recruitment-pipelines.update', $pipeline), [
        'name' => $pipeline->name,
        'is_default' => true,
        'stages' => $pipeline->stages->map(fn ($s) => [
            'id' => $s->id, 'name' => $s->name, 'kind' => $s->kind,
            'applicant_message' => str_repeat('a', CandidateEmails::MESSAGE_MAX + 1),
        ])->all(),
    ])->assertSessionHasErrors('stages.0.applicant_message');
});

test('the pipelines screen carries the standard wording for the editor', function () {
    actingAsSuperAdmin();
    seedDefaultPipeline();

    $this->get(route('setup.recruitment-pipelines.index'))
        ->assertInertia(fn ($page) => $page
            ->where('candidate_emails.defaults.rejected', CandidateEmails::DEFAULT_MESSAGES['rejected'])
            ->where('candidate_emails.max', CandidateEmails::MESSAGE_MAX)
            ->where('pipelines.0.stages.0.notify_applicant', true));
});

test('a posting can switch candidate emails off', function () {
    actingAsSuperAdmin();
    $pipeline = seedDefaultPipeline();

    $this->post(route('recruitment.store'), [
        'title' => 'Quiet Role',
        'recruitment_pipeline_id' => $pipeline->id,
        'employment_type' => 'regular',
        'openings' => 1,
        'status' => 'draft',
        'notify_applicants' => false,
    ])->assertSessionHasNoErrors();

    expect(JobPosting::where('title', 'Quiet Role')->first()->notify_applicants)->toBeFalse();
});

// ── The assistant ───────────────────────────────────────────────────────────

test('the assistant emails the candidate and reports it, and can hold it back', function () {
    $user = actingAsSuperAdmin();
    $application = candidateAt('applied');
    $assistant = app(RecruitmentModule::class);

    $moved = $assistant->run($user, 'move_application', ['applicant' => 'Jane Doe', 'stage' => 'Screening']);
    expect($moved->status)->toBe('done')
        ->and($moved->detail)->toBe('Emailed jane@example.com');

    $quiet = $assistant->run($user, 'reject_application', ['applicant' => 'Jane Doe', 'reason' => 'Not a fit', 'notify_candidate' => false]);
    expect($quiet->status)->toBe('done')
        ->and($quiet->detail)->toBeNull()
        ->and($application->fresh()->pipelineStage->kind)->toBe('lost')
        ->and(candidateMail())->toHaveCount(1);
});

test('the assistant placing a new candidate at a later stage sends one email, about that stage', function () {
    $user = actingAsSuperAdmin();
    seedDefaultPipeline();
    JobPosting::factory()->create(['title' => 'Backend Engineer', 'status' => 'open']);

    $result = app(RecruitmentModule::class)->run($user, 'add_application', [
        'posting' => 'Backend Engineer',
        'first_name' => 'Mark',
        'last_name' => 'Cruz',
        'email' => 'mark@example.com',
        'stage' => 'Offer',
    ]);

    $mail = candidateMail('mark@example.com');
    expect($result->status)->toBe('done')
        ->and($mail)->toHaveCount(1)
        ->and($mail[0]->subject)->toBe('Your application for Backend Engineer: Offer');
});

test('the migration leaves a pipeline\'s later lost stages quiet', function () {
    actingAsSuperAdmin();
    $pipeline = RecruitmentPipeline::factory()->create();

    foreach ([['Applied', 'open'], ['Hired', 'won'], ['Rejected', 'lost'], ['Withdrew', 'lost']] as $position => [$name, $kind]) {
        $pipeline->stages()->create(['name' => $name, 'kind' => $kind, 'position' => $position, 'notify_applicant' => true]);
    }

    $migration = require database_path('migrations/2026_11_27_000000_add_candidate_emails.php');
    $migration->down();
    $migration->up();

    $stages = $pipeline->fresh()->stages->keyBy('name');
    expect($stages['Rejected']->notify_applicant)->toBeTrue()
        ->and($stages['Withdrew']->notify_applicant)->toBeFalse()
        ->and($stages['Applied']->notify_applicant)->toBeTrue();
});
