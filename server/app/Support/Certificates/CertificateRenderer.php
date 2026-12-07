<?php

namespace App\Support\Certificates;

use App\Support\Documents\DocumentRenderer;
use Symfony\Component\HttpFoundation\Response;

/**
 * Draws a certificate (ADR 0111) — as the PDF that is downloaded and printed,
 * and as the same page for a browser to show.
 *
 * Both come from one template, `documents.certificates.sheet`, filled from
 * {@see CertificateSheet}: the PDF is {@see DocumentRenderer}'s rendering of
 * the page, and the screen shows the page itself, its faces fetched over HTTP
 * instead of read from disk. So the design's live preview, a certificate on
 * screen and its PDF are one drawing, not three that could drift apart.
 */
final class CertificateRenderer
{
    public function __construct(private readonly DocumentRenderer $documents) {}

    /**
     * The certificate as a page of HTML.
     */
    public function html(PrintableCertificate $certificate, bool $screen = false): string
    {
        return view('documents.certificates.sheet', [
            's' => CertificateSheet::build($certificate, $this->documents->letterhead(), $screen),
        ])->render();
    }

    /**
     * The certificate as a PDF, on a page of its own size.
     */
    public function pdf(PrintableCertificate $certificate): string
    {
        $page = $certificate->page();

        return $this->documents->pdf($this->html($certificate), [
            round($page['width'] / 25.4 * 72, 2),
            round($page['height'] / 25.4 * 72, 2),
        ]);
    }

    /**
     * The certificate for a browser to show: the page, and its size in
     * millimetres so it can be scaled to fit.
     *
     * @return array{html: string, width: float, height: float}
     */
    public function screen(PrintableCertificate $certificate): array
    {
        return ['html' => $this->html($certificate, true), ...$certificate->page()];
    }

    /**
     * Answer the PDF to the browser — shown in it, with a filename to save it by.
     */
    public function respond(PrintableCertificate $certificate): Response
    {
        return response($this->pdf($certificate), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$certificate->filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
