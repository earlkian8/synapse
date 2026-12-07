<?php

use App\Models\CertificateTemplate;
use App\Support\Certificates\CertificateCatalogue;
use App\Support\Certificates\CertificateDocuments;
use App\Support\Certificates\CertificateSheet;
use App\Support\Documents\DocumentRenderer;
use App\Support\Files\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
| A certificate on the company's own artwork (ADR 0111): the whole page is one
| picture made elsewhere, kept ready to print, and the name, words, signatures,
| details and code are set in boxes placed on it — each kept on the page, and
| each text fitted to its box rather than running over the artwork.
*/

/**
 * A design on artwork to post: the kind's standard, on the given picture.
 *
 * @param  array<string, mixed>  $elements  Changes to elements, by key.
 * @param  array<string, mixed>  $content
 * @return array<string, mixed>
 */
function artworkPayload(?string $image, array $elements = [], array $content = [], string $kind = 'training'): array
{
    $standard = CertificateCatalogue::standard($kind);
    $places = CertificateCatalogue::artworkPlaces('landscape');

    foreach ($elements as $key => $change) {
        $places[$key] = [...$places[$key], ...$change];
    }

    return [
        'kind' => $kind,
        'name' => 'Our artwork',
        'design' => [...$standard['design'], 'layout' => 'artwork', 'orientation' => 'landscape', 'border' => 'none', 'artwork' => ['image' => $image, 'elements' => $places]],
        'content' => [...$standard['content'], ...$content],
    ];
}

function uploadArtwork(int $width = 1600, int $height = 1131): string
{
    return test()->post(route('setup.certificates.assets'), [
        'purpose' => 'artwork',
        'file' => UploadedFile::fake()->image('certificate.png', $width, $height),
    ])->assertOk()->json('path');
}

/**
 * The placed elements of a sample certificate on a design, by key.
 *
 * @param  array<string, mixed>  $design
 * @param  array<string, mixed>  $content
 * @return array<string, array<string, mixed>>
 */
function placedElements(array $design, array $content): array
{
    $certificate = app(CertificateDocuments::class)->sample('training', $design, $content);
    $sheet = CertificateSheet::build($certificate, app(DocumentRenderer::class)->letterhead(), true);

    return collect($sheet['artwork'])->keyBy('key')->all();
}

beforeEach(fn () => Storage::fake(Uploads::DISK));

test('artwork is kept ready to print: no larger than 300 dots to the inch, as a JPEG, with its size', function () {
    actingAsSuperAdmin();

    $response = $this->post(route('setup.certificates.assets'), [
        'purpose' => 'artwork',
        'file' => UploadedFile::fake()->image('certificate.png', 5000, 3536),
    ])->assertOk();

    $path = $response->json('path');

    expect($path)->toEndWith('.jpg')
        ->and($response->json('width'))->toBe(3508)
        ->and($response->json('height'))->toBe(2481);
    Storage::disk(Uploads::DISK)->assertExists($path);
    expect(getimagesizefromstring(Storage::disk(Uploads::DISK)->get($path))['mime'])->toBe('image/jpeg');

    // A picture too small to be a page is refused.
    $this->post(route('setup.certificates.assets'), ['purpose' => 'artwork', 'file' => UploadedFile::fake()->image('tiny.png', 300, 200)])
        ->assertSessionHasErrors('file');
});

test('a design on artwork needs its artwork, and keeps every box on the page', function () {
    actingAsSuperAdmin();

    $this->post(route('setup.certificates.store'), artworkPayload(null))
        ->assertSessionHasErrors(['design.artwork.image' => 'Upload your artwork, or choose another layout.']);

    $this->post(route('setup.certificates.store'), artworkPayload(uploadArtwork(), ['title' => ['font' => 'comic-sans'], 'name' => ['size' => 400]]))
        ->assertSessionHasErrors(['design.artwork.elements.title.font', 'design.artwork.elements.name.size']);

    // A script face can't set the body.
    $this->post(route('setup.certificates.store'), artworkPayload(uploadArtwork(), ['body' => ['font' => 'pinyon']]))
        ->assertSessionHasErrors('design.artwork.elements.body.font');

    $path = uploadArtwork();
    $this->post(route('setup.certificates.store'), artworkPayload($path, ['title' => ['x' => 95, 'w' => 30, 'align' => 'right', 'color' => '#aa0000']]))
        ->assertSessionHasNoErrors();

    $design = CertificateTemplate::query()->firstOrFail();
    $title = CertificateCatalogue::resolve($design)['design']['artwork']['elements']['title'];

    expect($design->design['artwork']['image'])->toBe($path)
        ->and($title['x'])->toEqual(95)
        ->and($title['w'])->toEqual(5)
        ->and($title['align'])->toBe('right')
        ->and($title['color'])->toBe('#AA0000');

    // The editor is told how large the artwork is, to say how sharply it prints.
    $this->get(route('setup.certificates.edit', $design->hashid))
        ->assertInertia(fn (Assert $page) => $page
            ->where('draft.design.layout', 'artwork')
            ->where('artworkSize.width', 1600)
            ->where('artworkSize.height', 1131)
            ->has('catalogue.artwork.elements', count(CertificateCatalogue::ARTWORK_ELEMENTS)));
});

test('another company’s picture can’t be its artwork', function () {
    actingAsSuperAdmin();

    $this->post(route('setup.certificates.store'), artworkPayload('certificate-designs/999999/x.jpg'))
        ->assertSessionHasErrors('design.artwork.image');
});

test('each element is set in its box, its text fitted to it, and only what is shown is placed', function () {
    actingAsSuperAdmin();
    $payload = artworkPayload(uploadArtwork(), [
        // A narrow box for a long title: it is set smaller, never larger.
        'title' => ['w' => 30, 'h' => 8, 'size' => 30],
        'footer' => ['show' => false],
    ], ['title' => 'Certificate of Outstanding Achievement in Operational Excellence']);

    $placed = placedElements($payload['design'], $payload['content']);

    expect($placed)->not->toHaveKey('footer')
        ->and($placed['title']['pt'])->toBeLessThan(30)
        ->and($placed['title']['left'])->toEqual(round(0.15 * 297, 2))
        ->and($placed['subtitle']['pt'])->toEqual(14.0)
        ->and($placed['name']['nowrap'])->toBeTrue()
        ->and($placed['qr']['qrSize'])->toBeLessThanOrEqual($placed['qr']['width']);

    // The QR code follows the switch under Layout.
    $payload['design']['show']['qr'] = false;
    expect(placedElements($payload['design'], $payload['content']))->not->toHaveKey('qr');

    // The page draws the artwork at full strength, with each box clipping what it holds.
    $html = $this->postJson(route('setup.certificates.preview'), $payload)->assertOk()->json('html');

    expect($html)->toContain('class="aw"')
        ->and($html)->toContain('overflow: hidden')
        ->and($html)->toContain('data:image/jpeg;base64,')
        ->and($html)->toContain('Maria Clara Santos')
        ->and($html)->not->toContain('<script');

    $pdf = $this->post(route('setup.certificates.preview-pdf'), $payload)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue();
});

test('a design saved before artwork existed opens with every element in its starting place', function () {
    actingAsSuperAdmin();
    $standard = CertificateCatalogue::standard('award');
    unset($standard['design']['artwork']);
    $design = CertificateTemplate::create(['kind' => 'award', 'name' => 'Older', 'is_default' => false, ...$standard]);

    $artwork = CertificateCatalogue::resolve($design)['design']['artwork'];

    expect($artwork['image'])->toBeNull()
        ->and(array_keys($artwork['elements']))->toBe(array_keys(CertificateCatalogue::ARTWORK_ELEMENTS))
        ->and($artwork['elements']['name'])->toMatchArray(CertificateCatalogue::artworkPlaces('landscape')['name']);
});

test('artwork no design uses any more is deleted', function () {
    actingAsSuperAdmin();
    $path = uploadArtwork();

    $this->post(route('setup.certificates.store'), artworkPayload($path))->assertSessionHasNoErrors();
    $design = CertificateTemplate::query()->firstOrFail();

    // Another layout chosen and the artwork removed: it goes.
    $payload = artworkPayload(null);
    $payload['design']['layout'] = 'heritage';
    $this->post(route('setup.certificates.update', $design->hashid), $payload)->assertSessionHasNoErrors();

    Storage::disk(Uploads::DISK)->assertMissing($path);
});
