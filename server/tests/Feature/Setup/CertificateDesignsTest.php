<?php

use App\Models\ActivityLog;
use App\Models\AwardType;
use App\Models\CertificateTemplate;
use App\Models\TrainingProgram;
use App\Support\Certificates\CertificateAssets;
use App\Support\Certificates\CertificateCatalogue;
use App\Support\Certificates\CertificateTemplates;
use App\Support\Files\Uploads;
use App\Support\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Company Setup → Certificates (ADR 0111): a company's own designs for its
| training, award and employment certificates — made, changed, copied, made the
| default, archived, restored and deleted through one workflow, each step
| audited — with a preview drawn by the renderer certificates print with, and
| pictures that belong to the company that uploaded them.
*/

/**
 * A design to post: the kind's standard, named, with changes.
 *
 * @param  array<string, mixed>  $design
 * @param  array<string, mixed>  $content
 * @return array<string, mixed>
 */
function designPayload(string $kind = 'training', string $name = 'Gold seal', array $design = [], array $content = []): array
{
    $standard = CertificateCatalogue::standard($kind);

    return [
        'kind' => $kind,
        'name' => $name,
        'design' => array_replace_recursive($standard['design'], $design),
        'content' => array_replace($standard['content'], $content),
    ];
}

function makeDesign(string $kind = 'training', string $name = 'Gold seal', bool $default = false): CertificateTemplate
{
    $standard = CertificateCatalogue::standard($kind);

    return CertificateTemplate::create(['kind' => $kind, 'name' => $name, 'is_default' => $default, ...$standard]);
}

beforeEach(fn () => Storage::fake(Uploads::DISK));

test('the screen lists the designs by kind, with the standard each kind prints with until it has one', function () {
    actingAsUserWith(['setup.certificates.view']);
    makeDesign('award', 'Gala night', true);

    $this->get(route('setup.certificates.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('setup/certificates')
            ->has('designs', 1)
            ->where('designs.0.name', 'Gala night')
            ->where('designs.0.is_default', true)
            ->where('designs.0.design.layout', 'gala')
            ->has('kinds', 3)
            ->where('kinds.0.standard_url', route('setup.certificates.standard', 'training'))
            ->where('can.manage', false));
});

test('the first design of a kind becomes its default, and making another the default hands it over', function () {
    actingAsSuperAdmin();

    $this->post(route('setup.certificates.store'), designPayload(name: 'Classic'))->assertSessionHasNoErrors();
    $classic = CertificateTemplate::query()->where('name', 'Classic')->firstOrFail();
    assertToast('success', 'now print with it');

    $this->post(route('setup.certificates.store'), designPayload(name: 'Modern', design: ['layout' => 'modern']))->assertSessionHasNoErrors();
    $modern = CertificateTemplate::query()->where('name', 'Modern')->firstOrFail();

    expect($classic->fresh()->is_default)->toBeTrue()
        ->and($modern->is_default)->toBeFalse()
        ->and($modern->created_by)->not->toBeNull()
        ->and(CertificateTemplates::defaultFor('training')->is($classic))->toBeTrue();

    $this->patch(route('setup.certificates.default', $modern->hashid))->assertRedirect();

    expect($classic->fresh()->is_default)->toBeFalse()
        ->and($modern->fresh()->is_default)->toBeTrue()
        ->and(CertificateTemplates::defaultFor('training')->is($modern))->toBeTrue();
});

test('a design is stored whole, whatever was left out, and only from the choices on offer', function () {
    actingAsSuperAdmin();

    $payload = designPayload(design: ['colors' => ['primary' => '#123456'], 'fonts' => ['heading' => 'greatvibes']]);
    $this->post(route('setup.certificates.store'), $payload)->assertSessionHasNoErrors();

    $design = CertificateTemplate::query()->firstOrFail()->design;

    expect($design['colors']['primary'])->toBe('#123456')
        ->and($design['fonts']['heading'])->toBe('greatvibes')
        ->and(array_keys($design))->toEqualCanonicalizing(array_keys(CertificateCatalogue::standard('training')['design']));

    $this->post(route('setup.certificates.store'), designPayload(design: [
        'layout' => 'poster',
        'colors' => ['accent' => 'gold'],
        'fonts' => ['body' => 'pinyon'],
    ]))->assertSessionHasErrors(['design.layout', 'design.colors.accent', 'design.fonts.body']);
});

test('words may only name fields their kind can fill', function () {
    actingAsSuperAdmin();

    $this->post(route('setup.certificates.store'), designPayload('employment', content: [
        'body' => 'This certifies that {{recipient_name}} completed {{program_name}}.',
        'signatories' => [['name' => '{{company_signatory_name}}', 'title' => '{{boss_title}}', 'signature' => null]],
    ]))->assertSessionHasErrors(['content.body', 'content.signatories.0.title']);

    expect(session('errors')->first('content.body'))->toContain('{{program_name}}');

    $this->post(route('setup.certificates.store'), designPayload('training', content: [
        'body' => 'This certifies that {{ recipient_name }} completed **{{program_name}}**.',
    ]))->assertSessionHasNoErrors();
});

test('a design is edited, copied, archived, restored and deleted, and each step is audited', function () {
    actingAsSuperAdmin();
    $design = makeDesign(default: true);

    $this->post(route('setup.certificates.update', $design->hashid), [...designPayload(name: 'Gold seal II'), 'is_default' => true])->assertSessionHasNoErrors();
    $this->post(route('setup.certificates.duplicate', $design->hashid))->assertRedirect();
    $copy = CertificateTemplate::query()->where('name', 'Gold seal II (copy)')->firstOrFail();

    expect($copy->is_default)->toBeFalse()
        ->and($copy->design)->toBe($design->fresh()->design);

    $this->delete(route('setup.certificates.destroy', $design->hashid))->assertRedirect(route('setup.certificates.index'));
    assertToast('success', 'standard design is used');

    expect($design->fresh()->trashed())->toBeTrue()
        ->and($design->fresh()->is_default)->toBeFalse()
        ->and(CertificateTemplates::defaultFor('training')->exists)->toBeFalse();

    $this->patch(route('setup.certificates.restore', $design->hashid))->assertRedirect();
    $this->delete(route('setup.certificates.destroy', $copy->hashid));
    $this->delete(route('setup.certificates.force-delete', $copy->hashid));

    expect(CertificateTemplate::withTrashed()->whereKey($copy->id)->exists())->toBeFalse()
        ->and(ActivityLog::query()->where('log_name', 'company-setup')->orderBy('id')->pluck('description')->all())->toBe([
            'Updated the certificate design "Gold seal II"',
            'Copied the certificate design "Gold seal II" as "Gold seal II (copy)"',
            'Archived the certificate design "Gold seal II"',
            'Restored the certificate design "Gold seal II"',
            'Archived the certificate design "Gold seal II (copy)"',
            'Permanently deleted the certificate design "Gold seal II (copy)"',
        ]);
});

test('a program or award type that chose an archived design prints with the default', function () {
    actingAsSuperAdmin();
    $default = makeDesign(name: 'House', default: true);
    $chosen = makeDesign(name: 'Safety');
    $program = TrainingProgram::create(['name' => 'Fire drill', 'issues_certificate' => true, 'certificate_template_id' => $chosen->id]);

    expect(CertificateTemplates::forProgram($program)->is($chosen))->toBeTrue();

    $this->delete(route('setup.certificates.destroy', $chosen->hashid));

    expect(CertificateTemplates::forProgram($program->fresh())->is($default))->toBeTrue();

    // An archived design, or one of another kind, can't be chosen.
    $this->post(route('training.update', $program->hashid), ['name' => 'Fire drill', 'certificate_template_id' => $chosen->id])
        ->assertSessionHasErrors('certificate_template_id');
    $award = makeDesign('award', 'Gala');
    $this->post(route('training.update', $program->hashid), ['name' => 'Fire drill', 'certificate_template_id' => $award->id])
        ->assertSessionHasErrors('certificate_template_id');

    $type = AwardType::create(['name' => 'Star', 'is_active' => true]);
    $this->post(route('setup.award-types.update', $type->hashid), ['name' => 'Star', 'issues_certificate' => false, 'certificate_template_id' => $award->id])
        ->assertSessionHasNoErrors();

    expect($type->fresh()->issues_certificate)->toBeFalse()
        ->and($type->fresh()->certificate_template_id)->toBe($award->id);
});

test('the editor opens on the kind’s standard, or on a copy of a design', function () {
    actingAsSuperAdmin();
    $design = makeDesign('award', 'Gala night', true);

    $this->get(route('setup.certificates.create', ['kind' => 'employment']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('setup/certificate-design')
            ->where('template', null)
            ->where('draft.kind', 'employment')
            ->where('draft.is_default', true)
            ->where('draft.design.layout', 'letter')
            ->has('catalogue.layouts', count(CertificateCatalogue::LAYOUTS))
            ->has('catalogue.fields.employment'));

    $this->get(route('setup.certificates.create', ['kind' => 'award', 'from' => $design->hashid]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('draft.name', 'Gala night (copy)')
            ->where('draft.is_default', false)
            ->where('draft.design.layout', 'gala'));
});

test('the preview draws an unsaved design on a sample person, and as a PDF', function () {
    actingAsSuperAdmin();
    $payload = designPayload(content: ['title' => 'Certificate of Excellence']);

    $sheet = $this->postJson(route('setup.certificates.preview'), $payload)->assertOk();

    expect($sheet->json('width'))->toEqual(297.0)
        ->and($sheet->json('height'))->toEqual(210.0)
        ->and($sheet->json('html'))->toContain('Certificate of Excellence')
        ->and($sheet->json('html'))->toContain('Maria Clara Santos')
        ->and($sheet->json('html'))->not->toContain('<script');

    // Half-finished is fine: what is missing comes from the standard.
    $this->postJson(route('setup.certificates.preview'), ['kind' => 'award', 'design' => ['layout' => 'minimal']])->assertOk();

    $pdf = $this->post(route('setup.certificates.preview-pdf'), $payload)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue();
});

test('a saved design’s page is framed only by the app, and runs nothing', function () {
    actingAsUserWith(['setup.certificates.view']);
    $design = makeDesign();

    $response = $this->get(route('setup.certificates.sheet', $design->hashid))->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'")
        ->and($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")
        ->and($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($response->getContent())->toContain('Maria Clara Santos');

    // Every other page still refuses to be framed.
    expect($this->get(route('setup.certificates.index'))->headers->get('X-Frame-Options'))->toBe('DENY');
});

test('people who may only look can’t change, preview or upload', function () {
    actingAsUserWith(['setup.certificates.view']);
    $design = makeDesign();

    $this->get(route('setup.certificates.edit', $design->hashid))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.manage', false));
    $this->post(route('setup.certificates.store'), designPayload())->assertForbidden();
    $this->post(route('setup.certificates.update', $design->hashid), designPayload())->assertForbidden();
    $this->postJson(route('setup.certificates.preview'), designPayload())->assertForbidden();
    $this->post(route('setup.certificates.assets'), ['file' => UploadedFile::fake()->image('sig.png')])->assertForbidden();

    actingAsUserWith([]);
    $this->get(route('setup.certificates.index'))->assertForbidden();
});

test('a picture belongs to the company that uploaded it, and is deleted once no design uses it', function () {
    actingAsSuperAdmin();

    $path = $this->post(route('setup.certificates.assets'), ['file' => UploadedFile::fake()->image('signature.png', 600, 200)])
        ->assertOk()
        ->json('path');
    $orgId = app(Tenancy::class)->id();

    expect($path)->toStartWith("certificate-designs/{$orgId}/")
        ->and(CertificateAssets::owned($path))->toBeTrue();
    Storage::disk(Uploads::DISK)->assertExists($path);

    $signed = designPayload(content: ['signatories' => [['name' => 'Ana Reyes', 'title' => 'HR Manager', 'signature' => $path]]]);
    $this->post(route('setup.certificates.store'), $signed)->assertSessionHasNoErrors();
    $design = CertificateTemplate::query()->firstOrFail();

    expect($design->content['signatories'][0]['signature'])->toBe($path);

    // Another company's picture is refused.
    $this->post(route('setup.certificates.update', $design->hashid), designPayload(design: ['background' => ['image' => 'certificate-designs/999999/x.png']]))
        ->assertSessionHasErrors('design.background.image');

    // Dropped from the design, the picture goes.
    $this->post(route('setup.certificates.update', $design->hashid), designPayload(content: ['signatories' => [['name' => 'Ana Reyes', 'title' => 'HR Manager', 'signature' => null]]]))
        ->assertSessionHasNoErrors();

    Storage::disk(Uploads::DISK)->assertMissing($path);

    $this->post(route('setup.certificates.assets'), ['file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors('file');
});

test('a picture used by another design is kept when one design lets it go', function () {
    actingAsSuperAdmin();
    $path = $this->post(route('setup.certificates.assets'), ['file' => UploadedFile::fake()->image('bg.jpg', 800, 600)])->json('path');

    $this->post(route('setup.certificates.store'), designPayload(name: 'One', design: ['background' => ['image' => $path, 'opacity' => 20]]));
    $one = CertificateTemplate::query()->where('name', 'One')->firstOrFail();
    $this->post(route('setup.certificates.duplicate', $one->hashid));

    $this->delete(route('setup.certificates.destroy', $one->hashid));
    $this->delete(route('setup.certificates.force-delete', $one->hashid));

    Storage::disk(Uploads::DISK)->assertExists($path);
});

test('a design made in the editor opens again, in the library and the editor, with who made it', function () {
    $user = actingAsSuperAdmin();
    $this->post(route('setup.certificates.store'), designPayload(name: 'Made here'))->assertSessionHasNoErrors();
    $design = CertificateTemplate::query()->where('name', 'Made here')->firstOrFail();

    expect($design->created_by)->toBe($user->id);

    $this->get(route('setup.certificates.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('designs.0.created_by', $user->full_name));
    $this->get(route('setup.certificates.edit', $design->hashid))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('template.created_by', $user->full_name));
});
