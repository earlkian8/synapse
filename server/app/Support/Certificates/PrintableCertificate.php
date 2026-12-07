<?php

namespace App\Support\Certificates;

/**
 * One certificate ready to print (ADR 0111): the design it prints with, made
 * complete by {@see CertificateCatalogue}, the values its merge fields take,
 * the code it can be checked by, and what its file is called.
 *
 * Built by {@see CertificateDocuments} for a real record, or with sample values
 * for a design's preview; drawn by {@see CertificateRenderer}.
 */
final readonly class PrintableCertificate
{
    /**
     * @param  array<string, mixed>  $design  Complete, as {@see CertificateCatalogue::design()} returns it.
     * @param  array<string, mixed>  $content  Complete, as {@see CertificateCatalogue::content()} returns it.
     * @param  array<string, string|null>  $values  Each merge field's value.
     * @param  ?string  $code  The verification code, or null for a sample.
     */
    public function __construct(
        public string $kind,
        public array $design,
        public array $content,
        public array $values,
        public ?string $code,
        public string $filename,
        public bool $sample = false,
    ) {}

    /** The page's width and height in millimetres, as oriented. */
    public function page(): array
    {
        $paper = CertificateCatalogue::PAPERS[$this->design['paper']];
        $landscape = $this->design['orientation'] === 'landscape';

        return [
            'width' => $landscape ? $paper['height'] : $paper['width'],
            'height' => $landscape ? $paper['width'] : $paper['height'],
        ];
    }

    /** What the page's title bar says: the certificate's title with the name. */
    public function documentTitle(): string
    {
        $title = trim(strip_tags(CertificateText::line($this->content['title'], $this->values)));
        $name = trim((string) ($this->values['recipient_name'] ?? ''));

        return html_entity_decode(trim($title.($name !== '' ? ' — '.$name : '')) ?: 'Certificate', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
