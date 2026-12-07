<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\CertificateAssetRequest;
use App\Http\Requests\Setup\CertificatePreviewRequest;
use App\Http\Requests\Setup\CertificateTemplateRequest;
use App\Http\Resources\CertificateTemplateResource;
use App\Models\CertificateTemplate;
use App\Queries\Setup\CertificateTemplatesScreen;
use App\Support\Certificates\CertificateAssets;
use App\Support\Certificates\CertificateCatalogue;
use App\Support\Certificates\CertificateDocuments;
use App\Support\Certificates\CertificateRenderer;
use App\Support\Certificates\CertificateTemplateWorkflow;
use App\Support\Certificates\PrintableCertificate;
use App\Support\Files\Uploads;
use App\Support\Hashid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Company Setup → Certificates (ADR 0111): the company's own certificate
 * designs — for completed training, for awards and for employment — and the
 * editor they are made in.
 *
 * Addressed by hashid; restore / force-delete take it as a string. The editor
 * previews a design as it is being made, on an invented person, by the same
 * drawing a real certificate is printed with ({@see CertificateRenderer}).
 * Thin controller: validation lives in {@see CertificateTemplateRequest}, every
 * write in {@see CertificateTemplateWorkflow}.
 */
class CertificateTemplateController extends Controller
{
    public function __construct(
        private readonly CertificateTemplateWorkflow $workflow,
        private readonly CertificateDocuments $documents,
        private readonly CertificateRenderer $renderer,
    ) {}

    public function index(Request $request, CertificateTemplatesScreen $screen): Response
    {
        return Inertia::render('setup/certificates', $screen->toArray($request));
    }

    /**
     * The editor, for a new design of a kind — starting from the kind's
     * standard, or from one of the company's designs (`?from=`).
     */
    public function create(Request $request): Response
    {
        $kind = in_array($request->query('kind'), CertificateCatalogue::KINDS, true) ? (string) $request->query('kind') : 'training';
        $from = $this->startingPoint($request->query('from'), $kind);
        $standard = CertificateCatalogue::standard($kind);

        $draft = [
            'kind' => $kind,
            'name' => $from !== null ? mb_substr($from->name.' (copy)', 0, 120) : '',
            'is_default' => ! CertificateTemplate::query()->ofKind($kind)->where('is_default', true)->exists(),
            'design' => $from !== null ? CertificateCatalogue::design($from->design, $kind) : $standard['design'],
            'content' => $from !== null ? CertificateCatalogue::content($from->content, $kind) : $standard['content'],
        ];

        return $this->editor($request, null, $draft);
    }

    public function edit(Request $request, CertificateTemplate $certificateTemplate): Response
    {
        $certificateTemplate->loadCount(['trainingPrograms', 'awardTypes'])->load('creator:id,first_name,middle_name,last_name,suffix');
        $resolved = CertificateCatalogue::resolve($certificateTemplate);

        return $this->editor($request, $certificateTemplate, [
            'kind' => $certificateTemplate->kind,
            'name' => $certificateTemplate->name,
            'is_default' => $certificateTemplate->is_default,
            ...$resolved,
        ]);
    }

    public function store(CertificateTemplateRequest $request): RedirectResponse
    {
        $template = $this->workflow->create($request->validated(), $request->user());

        return $this->respond(
            $template->is_default
                ? "Design saved. {$this->kindLabel($template)} now print with it."
                : 'Design saved.',
            to: route('setup.certificates.edit', $template),
        );
    }

    public function update(CertificateTemplateRequest $request, CertificateTemplate $certificateTemplate): RedirectResponse
    {
        $this->workflow->update($certificateTemplate, $request->validated());

        return $this->respond('Design saved. Certificates made with it print the new design; what they say stays as it was.');
    }

    public function duplicate(Request $request, CertificateTemplate $certificateTemplate): RedirectResponse
    {
        $copy = $this->workflow->duplicate($certificateTemplate, $request->user());

        return $this->respond("Copied as \"{$copy->name}\".", to: route('setup.certificates.edit', $copy));
    }

    public function makeDefault(CertificateTemplate $certificateTemplate): RedirectResponse
    {
        $this->workflow->makeDefault($certificateTemplate);

        return $this->respond("\"{$certificateTemplate->name}\" is now the default for {$this->kindLabel($certificateTemplate, lower: true)}.");
    }

    public function destroy(CertificateTemplate $certificateTemplate): RedirectResponse
    {
        $wasDefault = $certificateTemplate->is_default;

        $this->workflow->archive($certificateTemplate);

        return $this->respond(
            $wasDefault
                ? 'Design archived. It was the default, so the standard design is used until you choose another.'
                : 'Design archived. Anything that used it prints with the default design.',
            to: route('setup.certificates.index'),
        );
    }

    public function restore(string $certificateTemplate): RedirectResponse
    {
        $this->workflow->restore($this->findTrashed($certificateTemplate));

        return $this->respond('Design restored.');
    }

    public function forceDelete(string $certificateTemplate): RedirectResponse
    {
        $this->workflow->forceDelete($this->findTrashed($certificateTemplate));

        return $this->respond('Design permanently deleted.');
    }

    /**
     * A saved design on the sample person, as a page — the library's
     * thumbnails.
     */
    public function sheet(CertificateTemplate $certificateTemplate): HttpResponse
    {
        return $this->page($this->documents->sample($certificateTemplate->kind, $certificateTemplate->design, $certificateTemplate->content));
    }

    /**
     * A kind's standard design on the sample person, as a page.
     */
    public function standard(string $kind): HttpResponse
    {
        abort_unless(in_array($kind, CertificateCatalogue::KINDS, true), 404);

        return $this->page($this->documents->sample($kind, null, null));
    }

    /**
     * The design on screen, unsaved, on the sample person: the page and its
     * size. Writes nothing.
     */
    public function preview(CertificatePreviewRequest $request): JsonResponse
    {
        return response()->json($this->renderer->screen($this->sample($request)));
    }

    /**
     * The design on screen, unsaved, as the PDF it would print as.
     */
    public function previewPdf(CertificatePreviewRequest $request): HttpResponse
    {
        return $this->renderer->respond($this->sample($request));
    }

    /**
     * Keep a picture for a design — a signature, the page's background or the
     * company's own artwork — as it is chosen, so the preview can show it
     * before the design is saved. Artwork is answered with its size in pixels,
     * for the editor to say how sharply it will print.
     */
    public function asset(CertificateAssetRequest $request): JsonResponse
    {
        if ($request->input('purpose') === 'artwork') {
            $stored = CertificateAssets::storeArtwork($request->file('file'));

            if ($stored === null) {
                throw ValidationException::withMessages(['file' => 'That picture couldn’t be read. Export it again as a PNG or JPG.']);
            }

            return response()->json([...$stored, 'url' => Uploads::url($stored['path'])]);
        }

        $path = CertificateAssets::store($request->file('file'));

        return response()->json(['path' => $path, 'url' => Uploads::url($path)]);
    }

    /**
     * @param  array<string, mixed>  $draft
     */
    private function editor(Request $request, ?CertificateTemplate $template, array $draft): Response
    {
        $paths = CertificateAssets::referenced($draft['design'], $draft['content']);

        return Inertia::render('setup/certificate-design', [
            'template' => $template ? (new CertificateTemplateResource($template))->resolve($request) : null,
            'draft' => $draft,
            'assets' => collect($paths)->mapWithKeys(fn (string $path): array => [$path => Uploads::url($path)])->all(),
            'artworkSize' => is_string($artwork = $draft['design']['artwork']['image'] ?? null) ? CertificateAssets::dimensions($artwork) : null,
            'catalogue' => CertificateCatalogue::forEditor(),
            'can' => ['manage' => $request->user()->can('setup.certificates.manage')],
        ]);
    }

    private function sample(CertificatePreviewRequest $request): PrintableCertificate
    {
        return $this->documents->sample(
            (string) $request->validated('kind'),
            (array) $request->input('design', []),
            (array) $request->input('content', []),
        );
    }

    /**
     * A certificate's page for a frame: no scripts, nothing fetched from
     * anywhere but here.
     */
    private function page(PrintableCertificate $certificate): HttpResponse
    {
        return response($this->renderer->html($certificate, true), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; img-src data: 'self'; font-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function startingPoint(mixed $hashid, string $kind): ?CertificateTemplate
    {
        $id = is_string($hashid) ? Hashid::decode($hashid) : null;

        return $id === null ? null : CertificateTemplate::query()->ofKind($kind)->find($id);
    }

    private function findTrashed(string $hashid): CertificateTemplate
    {
        $id = Hashid::decode($hashid);

        abort_if($id === null, 404);

        return CertificateTemplate::onlyTrashed()->findOrFail($id);
    }

    private function kindLabel(CertificateTemplate $template, bool $lower = false): string
    {
        $label = CertificateCatalogue::KIND_LABELS[$template->kind];

        return $lower && $template->kind !== 'employment' ? mb_strtolower($label) : $label;
    }

    private function respond(string $message, string $type = 'success', ?string $to = null): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return $to !== null ? redirect()->to($to) : back();
    }
}
