<?php

use App\Models\ActivityLog;
use App\Models\AwardType;
use App\Models\CertificateTemplate;
use App\Models\CertificateVerification;
use App\Models\Employee;
use App\Models\EmployeeAward;
use App\Models\EmployeeCertification;
use App\Models\OffboardingCase;
use App\Models\TrainingProgram;
use App\Models\User;
use App\Support\Certificates\CertificateCatalogue;
use App\Support\Certificates\CertificateVerifications;
use App\Support\Tenancy;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

/*
| Certificates in the company's design (ADR 0111): a training certificate and
| an award's, on screen and as PDFs, for HR and for their holder; the
| Certificate of Employment in the default design; the app's short-lived links;
| and the public check of the code each one carries.
*/

/**
 * A person with an account and the given permissions, and their employee record.
 *
 * @param  list<string>  $permissions
 * @return array{0: User, 1: Employee}
 */
function certificateHolder(array $permissions): array
{
    // The role first: it binds the test's company, which the account then joins.
    $role = makeRole('holder-'.Str::random(8), $permissions);
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->attach($role);
    $employee = Employee::factory()->create(['user_id' => $user->id, 'first_name' => 'Lorna', 'middle_name' => null, 'last_name' => 'Villanueva', 'suffix' => null]);

    return [$user, $employee];
}

function trainingCertificateFor(Employee $employee, array $program = [], array $certificate = []): EmployeeCertification
{
    $program = TrainingProgram::create(['name' => 'First Aid', 'provider' => 'Red Cross', 'issues_certificate' => true, ...$program]);
    $enrollment = $program->enrollments()->create(['employee_id' => $employee->id, 'status' => 'completed', 'completed_at' => now()->subDay(), 'score' => 92.5]);

    return EmployeeCertification::create([
        'employee_id' => $employee->id,
        'training_enrollment_id' => $enrollment->id,
        'name' => 'First Aid',
        'issuer' => 'Red Cross',
        'certificate_no' => 'TC-2026-00042',
        'issued_date' => today()->subDay(),
        'expiry_date' => today()->addYear(),
        ...$certificate,
    ]);
}

function awardFor(Employee $employee, array $type = []): EmployeeAward
{
    $type = AwardType::create(['name' => 'Employee of the Month', 'is_active' => true, 'points' => 100, ...$type]);

    return EmployeeAward::create(['employee_id' => $employee->id, 'award_type_id' => $type->id, 'awarded_on' => '2026-11-30', 'reason' => 'Closed the books early.']);
}

/** Look a code up as somebody with no account would. */
function verify(string $code)
{
    auth()->logout();
    app(Tenancy::class)->forget();

    return test()->get(route('certificates.verify', $code));
}

test('a training certificate is shown in its program’s design, and downloads as a PDF', function () {
    actingAsSuperAdmin();
    [, $employee] = certificateHolder([]);
    $design = CertificateTemplate::create(['kind' => 'training', 'name' => 'Safety', ...CertificateCatalogue::standard('training')]);
    $design->update(['content' => [...$design->content, 'title' => 'Safety Training Passport']]);
    $certificate = trainingCertificateFor($employee, ['certificate_template_id' => $design->id]);

    $this->get(route('training.certificates.show', $certificate))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('training/certificate')
            ->where('pdf_url', route('training.certificates.pdf', $certificate))
            ->where('sheet.width', 297)
            ->where('sheet.html', fn (string $html) => str_contains($html, 'Safety Training Passport')
                && str_contains($html, 'Lorna Villanueva')
                && str_contains($html, 'TC-2026-00042')));

    $pdf = $this->get(route('training.certificates.pdf', $certificate))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue()
        ->and($pdf->headers->get('Content-Disposition'))->toContain('certificate-lorna-villanueva-tc-2026-00042.pdf')
        ->and(CertificateVerification::query()->where('kind', 'training')->where('subject_id', $certificate->id)->count())->toBe(1);
});

test('a training certificate opens for its holder and HR, and for nobody else', function () {
    [$holder, $employee] = certificateHolder(['training.participate']);
    $certificate = trainingCertificateFor($employee);

    $this->actingAs($holder)->get(route('training.certificates.pdf', $certificate))->assertOk();

    [$colleague] = certificateHolder(['training.participate']);
    $this->actingAs($colleague)->get(route('training.certificates.show', $certificate))->assertNotFound();
    $this->actingAs($colleague)->get(route('training.certificates.pdf', $certificate))->assertNotFound();
});

test('an award’s certificate is numbered and audited the first time it is opened', function () {
    actingAsSuperAdmin();
    [, $employee] = certificateHolder([]);
    $award = awardFor($employee);

    $page = $this->get(route('awards.certificate', $award))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('awards/certificate')
            ->where('award.certificate_no', sprintf('AW-2026-%05d', $award->id))
            ->where('sheet.html', fn (string $html) => str_contains($html, 'Employee of the Month') && str_contains($html, 'Closed the books early.')));

    $this->get(route('awards.certificate.pdf', $award))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect($award->fresh()->certificate_no)->toBe(sprintf('AW-2026-%05d', $award->id))
        ->and($award->fresh()->certificate_issued_at)->not->toBeNull()
        ->and(ActivityLog::query()->where('log_name', 'awards')->where('description', 'like', 'Issued the Employee of the Month certificate%')->count())->toBe(1);
});

test('an award whose type gives no certificate has none, and only HR and the recipient open one', function () {
    [$recipient, $employee] = certificateHolder(['awards.participate']);
    $award = awardFor($employee);
    $plain = awardFor($employee, ['name' => 'High five', 'issues_certificate' => false]);

    $this->actingAs($recipient)->get(route('awards.certificate', $award))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('back', '/awards/wall'));
    $this->actingAs($recipient)->get(route('awards.certificate', $plain))->assertNotFound();

    [$colleague] = certificateHolder(['awards.participate']);
    $this->actingAs($colleague)->get(route('awards.certificate', $award))->assertNotFound();

    actingAsUserWith(['awards.view']);
    $this->get(route('awards.certificate.pdf', $award))->assertOk();
    $this->get(route('awards.index'))->assertInertia(fn (Assert $page) => $page
        ->where('awards', fn ($awards) => collect($awards)->firstWhere('id', $award->id)['certificate_url'] === route('awards.certificate', $award)
            && collect($awards)->firstWhere('id', $plain->id)['certificate_url'] === null));
});

test('the code on a certificate is checked by anyone: genuine, expired, withdrawn or unknown', function () {
    actingAsSuperAdmin();
    [, $employee] = certificateHolder([]);
    $certificate = trainingCertificateFor($employee);
    $code = CertificateVerifications::display(CertificateVerifications::codeFor('training', $certificate->id));

    expect($code)->toMatch('/^[2-9A-HJKMNP-Z]{5}-[2-9A-HJKMNP-Z]{5}$/')
        ->and(CertificateVerifications::codeFor('training', $certificate->id))->toBe(str_replace('-', '', $code));

    verify($code)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('verify-certificate')
        ->where('result.status', 'valid')
        ->where('result.holder', 'Lorna Villanueva')
        ->where('result.title', 'First Aid'));

    // Typed loosely, it is still found.
    $this->post(route('certificates.verify.lookup'), ['code' => strtolower(str_replace('-', ' ', $code))])
        ->assertRedirect(route('certificates.verify', $code));

    app(Tenancy::class)->set($employee->organization);
    $certificate->update(['expiry_date' => today()->subDay()]);
    verify($code)->assertInertia(fn (Assert $page) => $page->where('result.status', 'expired'));

    app(Tenancy::class)->set($employee->organization);
    $certificate->delete();
    verify($code)->assertInertia(fn (Assert $page) => $page
        ->where('result.status', 'withdrawn')
        ->where('result.holder', null));

    verify('ABCDE-FGHJK')->assertOk()->assertInertia(fn (Assert $page) => $page->where('result', null));
    verify(CertificateVerifications::SAMPLE)->assertInertia(fn (Assert $page) => $page->where('result', null));
});

test('the Certificate of Employment prints in the company’s default design for it', function () {
    actingAsSuperAdmin();
    $design = CertificateTemplate::create(['kind' => 'employment', 'name' => 'Letterhead', 'is_default' => true, ...CertificateCatalogue::standard('employment')]);
    $design->update(['content' => [...$design->content, 'footer' => 'Issued under the company seal.']]);
    [, $employee] = certificateHolder([]);
    $case = OffboardingCase::factory()->create(['employee_id' => $employee->id, 'status' => 'completed', 'completed_at' => now(), 'last_working_day' => today()->subDays(2)]);

    $response = $this->get(route('offboarding.documents.certificate', $case))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue()
        ->and($case->fresh()->certificate_no)->not->toBeNull()
        ->and(CertificateVerification::query()->where('kind', 'employment')->where('subject_id', $case->id)->exists())->toBeTrue();
});

test('the app opens a training or award certificate through a short-lived link, for its holder only', function () {
    [$holder, $employee] = certificateHolder(['training.participate', 'awards.participate']);
    $certificate = trainingCertificateFor($employee);
    $award = awardFor($employee);
    Sanctum::actingAs($holder);

    $training = $this->postJson("/api/training/certificates/{$certificate->id}/link")->assertOk()->json('data.url');
    $awarded = $this->postJson("/api/awards/{$award->id}/certificate-link")->assertOk()->json('data.url');

    expect($this->getJson('/api/awards')->json('data.0.certificate_url'))->not->toBeNull();

    auth()->forgetGuards();
    app(Tenancy::class)->forget();

    $this->get($training)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get($awarded)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get($training.'x')->assertForbidden();

    [$other] = certificateHolder([]);
    $forged = URL::temporarySignedRoute('api.documents.certificate-pdf', now()->addMinutes(5), ['kind' => 'award', 'subject' => $award->id, 'user' => $other->id]);
    $this->get($forged)->assertNotFound();

    expect(ActivityLog::query()->withoutGlobalScopes()->where('description', 'like', '%certificate%from the mobile app')->count())->toBe(1);
});
