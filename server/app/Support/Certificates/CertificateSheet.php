<?php

namespace App\Support\Certificates;

use Illuminate\Support\Str;

/**
 * Everything the page of one certificate needs (ADR 0111), worked out before
 * it reaches the template: where things go, in millimetres for the page as
 * oriented; the tones derived from the design's four colours; each text's
 * size in points, shrunk where a long name would not fit on its line; the
 * words with their fields filled; the ornaments drawn in the design's colours;
 * and the pictures embedded.
 *
 * The template (`documents.certificates.sheet`) only places what it is given,
 * so the page lays out the same in the PDF renderer and in a browser.
 */
final class CertificateSheet
{
    /** The text sizes each layout is drawn for, in points, at full scale. */
    private const TYPE = [
        'centered' => ['title' => 30, 'subtitle' => 13, 'name' => 46, 'body' => 13.5],
        'modern' => ['title' => 31, 'subtitle' => 12.5, 'name' => 42, 'body' => 12.5],
        'minimal' => ['title' => 15, 'subtitle' => 12, 'name' => 58, 'body' => 12.5],
        'letter' => ['title' => 21, 'subtitle' => 11.5, 'name' => 21, 'body' => 11.5],
    ];

    /** How large a category of face is set, against a script face. */
    private const NAME_FACTOR = ['script' => 1.0, 'serif' => 0.8, 'sans' => 0.72, 'display' => 0.64];

    private const TITLE_FACTOR = ['script' => 1.3, 'serif' => 1.0, 'sans' => 0.9, 'display' => 0.88];

    /** A face's average letter width, in ems — to tell when a line will not fit. */
    public const LETTER_WIDTH = ['script' => 0.44, 'serif' => 0.5, 'sans' => 0.56, 'display' => 0.74];

    /** Millimetres in a point. */
    public const PT = 0.3528;

    /** Dompdf's own allowance on a face's height (its `fontHeightRatio`). */
    private const PDF_HEIGHT_RATIO = 1.1;

    /**
     * @param  array{name: string, legal_name: string, address: ?string, phone: ?string, email: ?string, logo: ?string, signatory_name: ?string, signatory_title: ?string}  $company
     * @return array<string, mixed>
     */
    public static function build(PrintableCertificate $certificate, array $company, bool $screen): array
    {
        $design = $certificate->design;
        $content = $certificate->content;
        $values = $certificate->values;
        $layout = $design['layout'];
        $page = $certificate->page();
        $w = $page['width'];
        $h = $page['height'];
        $short = min($w, $h);
        $portrait = $h > $w;

        $artwork = $layout === 'artwork';
        $scale = $layout === 'letter'
            ? self::clamp($w / 210, 0.92, 1.2)
            : self::clamp($w / 297, 0.74, 1.06);

        $colors = self::colors($design['colors'], $layout);
        $categories = array_map(fn (string $key): string => CertificateCatalogue::FONTS[$key]['category'], $design['fonts']);
        $inset = $short * 0.045;
        $contentWidth = self::contentWidth($layout, $w, $short, $inset, $portrait);

        $type = self::TYPE[match ($layout) {
            'heritage', 'gala', 'geometric', 'artwork' => 'centered',
            default => $layout,
        }];
        $factor = fn (string $role): float => CertificateCatalogue::SIZES[$design['sizes'][$role]];

        $name = trim((string) ($values['recipient_name'] ?? ''));
        $namePt = $type['name'] * self::NAME_FACTOR[$categories['name']] * $scale * $factor('name');
        $namePt = min($namePt, self::fit($name, $contentWidth, $categories['name']));

        $titlePt = $type['title'] * self::TITLE_FACTOR[$categories['heading']] * $scale * $factor('title');
        $titleText = trim(strip_tags(CertificateText::line($content['title'], $values)));
        // A title may take two lines in its band; past that it is set smaller.
        $titlePt = min($titlePt, self::fit($titleText, ($layout === 'modern' && ! $portrait ? $w * 0.3 - 26 : $contentWidth) * 2, $categories['heading']));

        $body = $type['body'] * $scale * $factor('body');

        $qr = self::clamp($short * 0.095, 16, 24);
        $logoHeight = ['sm' => 9, 'md' => 13, 'lg' => 18][$design['logo']['size']] * min(1, $scale + 0.1);

        $code = $certificate->code;
        $verify = $design['show']['qr'] ? self::verification($code, $colors) : null;

        // A lone signatory beside the seal is balanced by the date on the other
        // side, the way certificates have long been laid out; the date then
        // leaves the small print.
        $centered = in_array($layout, ['heritage', 'gala', 'geometric'], true);
        $meta = self::meta($certificate);
        $dateCell = null;

        if ($centered && $design['seal']['show'] && count($content['signatories']) === 1 && $design['show']['dates']) {
            $label = $certificate->kind === 'award' ? 'Awarded' : 'Issued';
            $dateCell = collect($meta)->firstWhere('label', $label);
            $meta = array_values(array_filter($meta, fn (array $item): bool => $item['label'] !== $label));
        }

        $sheet = [
            'screen' => $screen,
            'documentTitle' => $certificate->documentTitle(),
            'layout' => $layout,
            'portrait' => $portrait,
            // Artwork carries its own frame.
            'border' => $artwork ? 'none' : $design['border'],
            'w' => self::r($w),
            'h' => self::r($h),
            'short' => self::r($short),
            'inset' => self::r($inset),
            'contentWidth' => self::r($contentWidth),
            'scale' => $scale,
            'lh' => [
                'heading' => self::lineFactor($design['fonts']['heading'], $screen),
                'name' => self::lineFactor($design['fonts']['name'], $screen),
                'body' => self::lineFactor($design['fonts']['body'], $screen),
            ],
            'c' => $colors,
            'font' => [
                'heading' => CertificateFonts::stack($design['fonts']['heading']),
                'name' => CertificateFonts::stack($design['fonts']['name']),
                'body' => CertificateFonts::stack($design['fonts']['body']),
                'headingCategory' => $categories['heading'],
            ],
            'fontFaces' => CertificateFonts::faces([...array_values($design['fonts']), ...($artwork ? CertificateArtwork::fonts($design) : [])], $screen),
            'pt' => [
                'title' => self::r($titlePt),
                'subtitle' => self::r($type['subtitle'] * $scale * $factor('body')),
                'name' => self::r($namePt),
                'body' => self::r($body),
                'company' => self::r(9 * max($scale, 0.86)),
                'sign' => self::r(9.5 * max($scale, 0.86)),
                'signTitle' => self::r(8 * max($scale, 0.86)),
                'meta' => self::r(7.5 * max($scale, 0.9)),
                'label' => self::r(6.5 * max($scale, 0.9)),
            ],
            'company' => $company,
            'logo' => $design['logo']['show'] ? $company['logo'] : null,
            'logoHeight' => self::r($logoHeight),
            // Artwork is the page itself, at full strength, sharp enough to print.
            'background' => $artwork
                ? CertificateAssets::embed($design['artwork']['image'], $w / $h, $screen ? CertificateAssets::SCREEN_PIXELS : CertificateAssets::ARTWORK_PIXELS)
                : CertificateAssets::embed($design['background']['image'], $w / $h, $screen ? CertificateAssets::SCREEN_PIXELS : CertificateAssets::BACKGROUND_PIXELS),
            'backgroundOpacity' => $artwork ? 1 : round($design['background']['opacity'] / 100, 2),
            'title' => CertificateText::line($content['title'], $values),
            'subtitle' => CertificateText::line($content['subtitle'], $values),
            'name' => $name,
            // Whether the body already names the person — the Letter layout
            // prints the name on its own only when it does not.
            'nameInBody' => (bool) preg_match('/\{\{\s*recipient_name\s*\}\}/', $content['body']),
            'paragraphs' => CertificateText::paragraphs($content['body'], $values),
            'footer' => CertificateText::line($content['footer'], $values),
            'signatories' => self::signatories($content['signatories'], $values),
            'seal' => [
                'show' => $design['seal']['show'] && $layout !== 'letter',
                'text' => $design['seal']['text'] !== '' ? Str::upper($design['seal']['text']) : self::initials($company['name']),
                'image' => CertificateOrnaments::seal($colors['accent'], $colors['sealRing']),
                'size' => self::r(self::clamp($short * 0.13, 22, 30)),
            ],
            'meta' => $meta,
            'dateCell' => $dateCell,
            'qr' => $verify === null ? null : [...$verify, 'size' => self::r($qr)],
            'ornaments' => self::ornaments($layout, $artwork ? 'none' : $design['border'], $colors),
            'cornerSize' => self::r($short * 0.09),
            'anglesSize' => self::r($short * 0.34),
        ];

        $sheet['artwork'] = $artwork ? CertificateArtwork::place($certificate, $sheet, $screen) : [];

        return $sheet;
    }

    /**
     * The design's four colours and the tones worked out from them. On the Gala
     * layout the main colour is the paper, so the words take whichever of the
     * paper colour and ink reads on it.
     *
     * @param  array{primary: string, accent: string, paper: string, ink: string}  $colors
     * @return array<string, string>
     */
    private static function colors(array $colors, string $layout): array
    {
        $dark = $layout === 'gala';
        $surface = $dark ? $colors['primary'] : $colors['paper'];
        $text = $dark ? CertificateColors::readable($colors['primary'], $colors['paper'], $colors['ink']) : $colors['ink'];
        $onPrimary = CertificateColors::readable($colors['primary'], $colors['paper'], $colors['ink']);

        return [
            ...$colors,
            'surface' => $surface,
            'text' => $text,
            'muted' => CertificateColors::mix($text, $surface, 0.34),
            'faint' => CertificateColors::mix($text, $surface, 0.8),
            'line' => $dark ? CertificateColors::mix($colors['accent'], $surface, 0.15) : CertificateColors::mix($text, $surface, 0.5),
            'heading' => match ($layout) {
                'gala' => $colors['accent'],
                'minimal' => $colors['accent'],
                default => $colors['primary'],
            },
            'name' => $dark ? $text : ($layout === 'minimal' ? $colors['ink'] : $colors['primary']),
            'onPrimary' => $onPrimary,
            'onPrimaryMuted' => CertificateColors::mix($onPrimary, $colors['primary'], 0.3),
            'sealRing' => CertificateColors::readable($colors['accent'], $colors['paper'], $colors['primary']),
            'qrDark' => CertificateColors::luminance($colors['ink']) < 0.25 ? $colors['ink'] : '#111111',
        ];
    }

    /**
     * How wide the words may run on a layout, in millimetres.
     */
    private static function contentWidth(string $layout, float $w, float $short, float $inset, bool $portrait): float
    {
        return match ($layout) {
            'modern' => $portrait ? $w - 36 : $w * 0.7 - 34,
            'minimal' => $w - 2 * $short * 0.12,
            'letter' => $w - 40,
            default => $w - 2 * ($inset + $short * 0.1),
        };
    }

    /** The largest size, in points, at which a line of text fits a width. */
    private static function fit(string $text, float $width, string $category): float
    {
        $length = max(1, mb_strlen($text));

        return $width / ($length * self::LETTER_WIDTH[$category] * self::PT);
    }

    /**
     * Who signs, their names and titles filled in. A signatory whose name comes
     * to nothing (no company signatory set yet) still gets a line to sign on.
     *
     * @param  list<array{name: string, title: string, signature: ?string}>  $signatories
     * @param  array<string, string|null>  $values
     * @return list<array{name: string, title: string, signature: ?string}>
     */
    private static function signatories(array $signatories, array $values): array
    {
        return array_map(function (array $s) use ($values): array {
            $name = CertificateText::line($s['name'], $values);
            $title = CertificateText::line($s['title'], $values);

            return [
                'name' => $name,
                'title' => $name === '' && $title === '' ? e('Authorized signatory') : $title,
                'signature' => CertificateAssets::embed($s['signature']),
            ];
        }, $signatories);
    }

    /**
     * The details printed in small type: the number, and the dates that matter
     * for the kind.
     *
     * @return list<array{label: string, value: string}>
     */
    private static function meta(PrintableCertificate $certificate): array
    {
        $show = $certificate->design['show'];
        $v = $certificate->values;
        $meta = [];

        if ($show['number'] && filled($v['certificate_no'] ?? null)) {
            $meta[] = ['label' => 'Certificate no.', 'value' => (string) $v['certificate_no']];
        }

        if ($show['dates']) {
            $dates = match ($certificate->kind) {
                'training' => [['Issued', $v['issue_date'] ?? null], ['Valid until', $v['valid_until'] ?? null]],
                'award' => [['Awarded', $v['award_date'] ?? null]],
                default => [['Issued', $v['issue_date'] ?? null]],
            };

            foreach ($dates as [$label, $value]) {
                if (filled($value)) {
                    $meta[] = ['label' => $label, 'value' => (string) $value];
                }
            }
        }

        return $meta;
    }

    /**
     * The QR code, which opens the certificate's own check, and for anyone
     * without a camera the address to type its code in at.
     *
     * @param  array<string, string>  $colors
     * @return array{image: string, code: string, address: string}
     */
    private static function verification(?string $code, array $colors): array
    {
        $code ??= CertificateVerifications::SAMPLE;
        $url = CertificateVerifications::url($code);

        return [
            'image' => CertificateOrnaments::qr($url, $colors['qrDark']),
            'code' => CertificateVerifications::display($code),
            'address' => (string) preg_replace('#^https?://#', '', route('certificates.verify.index')),
        ];
    }

    /**
     * @param  array<string, string>  $colors
     * @return array<string, string>
     */
    private static function ornaments(string $layout, string $border, array $colors): array
    {
        $ornaments = [];
        $ink = $colors['accent'];

        if ($border === 'ornate') {
            foreach (['tl', 'tr', 'bl', 'br'] as $corner) {
                $ornaments[$corner] = CertificateOrnaments::corner($ink, $corner);
            }
        }

        if (in_array($layout, ['heritage', 'gala', 'geometric'], true)) {
            $ornaments['divider'] = CertificateOrnaments::divider($ink);
        }

        if ($layout === 'gala') {
            $ornaments['laurel'] = CertificateOrnaments::laurel($colors['accent']);
        }

        if ($layout === 'geometric') {
            $ornaments['angleLeft'] = CertificateOrnaments::angles($colors['primary'], $colors['accent'], false);
            $ornaments['angleRight'] = CertificateOrnaments::angles($colors['primary'], $colors['accent'], true);
        }

        return $ornaments;
    }

    /** "Acme Holdings Inc." → "AHI": what a seal says when it is given no words. */
    private static function initials(string $name): string
    {
        $words = preg_split('/[\s\-]+/u', trim($name)) ?: [];
        $letters = collect($words)
            ->reject(fn (string $w): bool => in_array(Str::lower(rtrim($w, '.,')), ['inc', 'corp', 'co', 'ltd', 'llc', 'the', 'of', 'and', '&'], true))
            ->map(fn (string $w): string => mb_substr($w, 0, 1))
            ->implode('');

        return Str::upper(mb_substr($letters, 0, 3)) ?: Str::upper(mb_substr($name, 0, 2));
    }

    /**
     * What a line height is multiplied by for a face: 1 on screen; in the PDF,
     * whatever undoes the renderer sizing a line by the face's own height, so
     * a line is as tall in the PDF as in the browser.
     */
    public static function lineFactor(string $font, bool $screen): float
    {
        if ($screen) {
            return 1.0;
        }

        $height = CertificateCatalogue::FONTS[$font]['height'] ?? 1164;

        return round(1000 / ($height * self::PDF_HEIGHT_RATIO), 4);
    }

    private static function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }

    private static function r(float $value): float
    {
        return round($value, 2);
    }
}
