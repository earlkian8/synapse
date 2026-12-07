<?php

namespace App\Support\Certificates;

use App\Models\CertificateTemplate;
use Illuminate\Support\Arr;

/**
 * Everything a certificate design can be made of (ADR 0111), in one place: the
 * kinds of certificate, the layouts, the fonts, the colour palettes, the page
 * sizes, the merge fields each kind can say, and the standard design of each
 * kind that a company starts from.
 *
 * The request validates against these lists, the renderer reads only what
 * {@see self::design()} and {@see self::content()} return, and the editor is
 * sent {@see self::forEditor()} — so a setting is added here once, and a design
 * saved before it existed still prints, with the setting's default.
 */
final class CertificateCatalogue
{
    /** The kinds of certificate a design is for. */
    public const KINDS = ['training', 'award', 'employment'];

    public const KIND_LABELS = [
        'training' => 'Training certificates',
        'award' => 'Award certificates',
        'employment' => 'Certificates of Employment',
    ];

    /** The kinds, one at a time — "a training certificate design". */
    public const KIND_SINGULAR = [
        'training' => 'training certificate',
        'award' => 'award certificate',
        'employment' => 'Certificate of Employment',
    ];

    /**
     * How the page is composed. Each brings the orientation and frame it is
     * drawn for; both can be changed.
     *
     * @var array<string, array{label: string, description: string, orientation: string, border: string}>
     */
    public const LAYOUTS = [
        'heritage' => [
            'label' => 'Heritage',
            'description' => 'Framed and centred in the classic manner, with an ornament under the title and a seal between the signatures.',
            'orientation' => 'landscape',
            'border' => 'ornate',
        ],
        'gala' => [
            'label' => 'Gala',
            'description' => 'Your main colour as the paper, metallic ink and a laurel. Made for awards.',
            'orientation' => 'landscape',
            'border' => 'double',
        ],
        'modern' => [
            'label' => 'Modern',
            'description' => 'A band of colour carries the logo and title; the rest reads left to right.',
            'orientation' => 'landscape',
            'border' => 'none',
        ],
        'geometric' => [
            'label' => 'Geometric',
            'description' => 'Angled shapes in your colours across the top corners, the certificate centred under them.',
            'orientation' => 'landscape',
            'border' => 'none',
        ],
        'minimal' => [
            'label' => 'Minimal',
            'description' => 'Plenty of paper, one large name, and the details set out in a row along the foot.',
            'orientation' => 'landscape',
            'border' => 'none',
        ],
        'letter' => [
            'label' => 'Letter',
            'description' => 'A letter on your letterhead, numbered and signed: the form a Certificate of Employment takes.',
            'orientation' => 'portrait',
            'border' => 'none',
        ],
    ];

    /**
     * The typefaces a design can use. Bundled ones are open-licensed (OFL) and
     * live in `public/fonts/certificates`, read from disk for the PDF and over
     * HTTP on screen. Each style names the file that draws it; a family without
     * a true bold or italic draws it with its nearest face rather than letting
     * the PDF fall back to another typeface. The DejaVu families are built into
     * the PDF renderer.
     *
     * `category` decides which roles a face may take: script and display faces
     * are for titles and names, not for paragraphs. `height` is the face's
     * ascender less its descender, per 1000 units of its size — the PDF renderer
     * sizes a line by it, where a browser takes the line height as given, so
     * {@see CertificateSheet} sets lines by it for the PDF to match the screen.
     *
     * @var array<string, array{label: string, category: string, height: int, files?: array{normal: string, bold: string, italic: string, bold_italic: string}, system?: string}>
     */
    public const FONTS = [
        'cormorant' => [
            'label' => 'Cormorant Garamond',
            'category' => 'serif',
            'height' => 1211,
            'files' => ['normal' => 'cormorant-500', 'bold' => 'cormorant-700', 'italic' => 'cormorant-500-italic', 'bold_italic' => 'cormorant-500-italic'],
        ],
        'baskerville' => [
            'label' => 'Libre Baskerville',
            'category' => 'serif',
            'height' => 1240,
            'files' => ['normal' => 'baskerville-400', 'bold' => 'baskerville-700', 'italic' => 'baskerville-400-italic', 'bold_italic' => 'baskerville-400-italic'],
        ],
        'cinzel' => [
            'label' => 'Cinzel',
            'category' => 'display',
            'height' => 1348,
            'files' => ['normal' => 'cinzel-400', 'bold' => 'cinzel-700', 'italic' => 'cinzel-400', 'bold_italic' => 'cinzel-700'],
        ],
        'pinyon' => [
            'label' => 'Pinyon Script',
            'category' => 'script',
            'height' => 1247,
            'files' => ['normal' => 'pinyon-400', 'bold' => 'pinyon-400', 'italic' => 'pinyon-400', 'bold_italic' => 'pinyon-400'],
        ],
        'greatvibes' => [
            'label' => 'Great Vibes',
            'category' => 'script',
            'height' => 1252,
            'files' => ['normal' => 'greatvibes-400', 'bold' => 'greatvibes-400', 'italic' => 'greatvibes-400', 'bold_italic' => 'greatvibes-400'],
        ],
        'jost' => [
            'label' => 'Jost',
            'category' => 'sans',
            'height' => 1445,
            'files' => ['normal' => 'jost-400', 'bold' => 'jost-600', 'italic' => 'jost-400-italic', 'bold_italic' => 'jost-400-italic'],
        ],
        'manrope' => [
            'label' => 'Manrope',
            'category' => 'sans',
            'height' => 1366,
            'files' => ['normal' => 'manrope-400', 'bold' => 'manrope-700', 'italic' => 'manrope-400', 'bold_italic' => 'manrope-700'],
        ],
        'dejavu-serif' => ['label' => 'DejaVu Serif', 'category' => 'serif', 'height' => 1164, 'system' => 'DejaVu Serif'],
        'dejavu-sans' => ['label' => 'DejaVu Sans', 'category' => 'sans', 'height' => 1164, 'system' => 'DejaVu Sans'],
    ];

    /** The categories of face a paragraph may be set in. */
    public const BODY_CATEGORIES = ['serif', 'sans'];

    /**
     * Ready-made colour schemes; any colour can still be set on its own.
     * `primary` is the frame, the band and the title; `accent` the ornament and
     * rules; `paper` the page; `ink` the words.
     *
     * @var array<string, array{label: string, primary: string, accent: string, paper: string, ink: string}>
     */
    public const PALETTES = [
        'ivory-gold' => ['label' => 'Ivory & gold', 'primary' => '#1F2A44', 'accent' => '#B08D57', 'paper' => '#FBF7EE', 'ink' => '#2B2B2B'],
        'navy-teal' => ['label' => 'Navy & teal', 'primary' => '#0F2044', 'accent' => '#0ABFBF', 'paper' => '#FFFFFF', 'ink' => '#0F2044'],
        'midnight-gold' => ['label' => 'Midnight & gold', 'primary' => '#101A33', 'accent' => '#D4AF37', 'paper' => '#FFFDF6', 'ink' => '#101A33'],
        'forest' => ['label' => 'Forest', 'primary' => '#1E3B2F', 'accent' => '#B9975B', 'paper' => '#F7F5EF', 'ink' => '#1E2A24'],
        'burgundy' => ['label' => 'Burgundy', 'primary' => '#5A1A2B', 'accent' => '#C29A5B', 'paper' => '#FBF6F0', 'ink' => '#2B1A1F'],
        'slate-copper' => ['label' => 'Slate & copper', 'primary' => '#2E3A46', 'accent' => '#B5653A', 'paper' => '#F6F6F4', 'ink' => '#22292F'],
        'monochrome' => ['label' => 'Monochrome', 'primary' => '#1A1A1A', 'accent' => '#8A8A8A', 'paper' => '#FFFFFF', 'ink' => '#1A1A1A'],
    ];

    /** Page sizes in millimetres, portrait. */
    public const PAPERS = [
        'a4' => ['label' => 'A4', 'width' => 210.0, 'height' => 297.0],
        'letter' => ['label' => 'US Letter', 'width' => 215.9, 'height' => 279.4],
    ];

    public const ORIENTATIONS = ['landscape', 'portrait'];

    /** The frame drawn around the page. */
    public const BORDERS = [
        'none' => 'No frame',
        'single' => 'Single rule',
        'double' => 'Double rule',
        'ornate' => 'Double rule with corner ornaments',
    ];

    /** Steps for a text's size, against the layout's own. */
    public const SIZES = ['sm' => 0.86, 'md' => 1.0, 'lg' => 1.16];

    /** How many people can sign one certificate. */
    public const MAX_SIGNATORIES = 3;

    /** The most a text of the design can hold. */
    public const LIMITS = ['title' => 120, 'subtitle' => 160, 'body' => 3000, 'footer' => 300, 'signatory' => 120, 'seal' => 12];

    /**
     * The merge fields every kind can say: written `{{name}}` in any text of the
     * design, and filled from the certificate's record when it prints.
     *
     * @var array<string, string>
     */
    private const COMMON_FIELDS = [
        'recipient_name' => 'Recipient’s full name',
        'recipient_first_name' => 'Recipient’s first name',
        'employee_no' => 'Employee no.',
        'position' => 'Position',
        'department' => 'Department',
        'company_name' => 'Company name',
        'company_legal_name' => 'Registered company name',
        'company_address' => 'Company address',
        'company_signatory_name' => 'Company signatory',
        'company_signatory_title' => 'Company signatory’s title',
        'issue_date' => 'Date issued',
        'certificate_no' => 'Certificate no.',
    ];

    /** @var array<string, array<string, string>> */
    private const KIND_FIELDS = [
        'training' => [
            'program_name' => 'Program',
            'issuer' => 'Given by (provider or company)',
            'completion_date' => 'Date completed',
            'valid_until' => 'Valid until',
            'score' => 'Score',
        ],
        'award' => [
            'award_name' => 'Award',
            'award_date' => 'Date awarded',
            'citation' => 'Reason (citation)',
            'points' => 'Points',
        ],
        'employment' => [
            'date_hired' => 'Date hired',
            'last_day' => 'Last day',
            'employment_type' => 'Employment type',
            'tenure' => 'Length of service',
            'issue_day' => 'Day issued ("7th")',
            'issue_month_year' => 'Month and year issued',
        ],
    ];

    /**
     * The merge fields a kind can say, as name => label.
     *
     * @return array<string, string>
     */
    public static function fields(string $kind): array
    {
        return [...self::KIND_FIELDS[$kind] ?? [], ...self::COMMON_FIELDS];
    }

    /**
     * A kind's standard design: how it looks and what it says before a company
     * changes anything — and every setting's fallback.
     *
     * @return array{design: array<string, mixed>, content: array<string, mixed>}
     */
    public static function standard(string $kind): array
    {
        return match ($kind) {
            'award' => [
                'design' => self::designFor('gala', 'midnight-gold', ['heading' => 'cinzel', 'name' => 'greatvibes', 'body' => 'jost']),
                'content' => [
                    'title' => 'Certificate of Recognition',
                    'subtitle' => 'Proudly presented to',
                    'body' => "for being named **{{award_name}}** on {{award_date}}.\n\n*{{citation}}*",
                    'footer' => '',
                    'signatories' => [self::companySignatory()],
                ],
            ],
            'employment' => [
                'design' => self::designFor('letter', 'navy-teal', ['heading' => 'baskerville', 'name' => 'baskerville', 'body' => 'baskerville'], [
                    'seal' => ['show' => false, 'text' => ''],
                ]),
                'content' => [
                    'title' => 'Certificate of Employment',
                    'subtitle' => 'To whom it may concern:',
                    'body' => "This is to certify that **{{recipient_name}}** was employed by **{{company_legal_name}}** as **{{position}}** from **{{date_hired}}** to **{{last_day}}**.\n\n"
                        ."This certification is issued at the request of {{recipient_name}} for whatever legal purpose it may serve.\n\n"
                        .'Issued this {{issue_day}} day of {{issue_month_year}}.',
                    'footer' => 'Not valid with erasures or alterations.',
                    'signatories' => [self::companySignatory()],
                ],
            ],
            default => [
                'design' => self::designFor('heritage', 'ivory-gold', ['heading' => 'cinzel', 'name' => 'pinyon', 'body' => 'cormorant']),
                'content' => [
                    'title' => 'Certificate of Completion',
                    'subtitle' => 'This certifies that',
                    'body' => 'has successfully completed **{{program_name}}**, given by {{issuer}}, on {{completion_date}}.',
                    'footer' => '',
                    'signatories' => [self::companySignatory()],
                ],
            ],
        };
    }

    /**
     * A design's look, complete: every setting present and every value one the
     * renderer knows, what is missing or unknown taken from the kind's standard.
     *
     * @param  array<string, mixed>|null  $design
     * @return array{layout: string, orientation: string, paper: string, colors: array{primary: string, accent: string, paper: string, ink: string}, fonts: array{heading: string, name: string, body: string}, sizes: array{title: string, name: string, body: string}, border: string, background: array{image: ?string, opacity: int}, logo: array{show: bool, size: string}, seal: array{show: bool, text: string}, show: array{qr: bool, number: bool, dates: bool}}
     */
    public static function design(?array $design, string $kind): array
    {
        $standard = self::standard($kind)['design'];
        $design ??= [];

        $pick = fn (string $key, array $allowed) => in_array($v = Arr::get($design, $key), $allowed, true) ? $v : Arr::get($standard, $key);
        // A switch may arrive as a boolean or, from a form, as "1" / "0".
        $flag = function (string $key) use ($design, $standard): bool {
            $value = Arr::get($design, $key);
            $flag = is_bool($value) || is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) : null;

            return $flag ?? (bool) Arr::get($standard, $key);
        };
        $color = fn (string $key): string => is_string($v = Arr::get($design, "colors.{$key}")) && self::isColor($v) ? strtoupper($v) : $standard['colors'][$key];
        $font = function (string $role) use ($design, $standard): string {
            $value = Arr::get($design, "fonts.{$role}");

            return is_string($value) && self::fontAllowed($value, $role) ? $value : $standard['fonts'][$role];
        };

        $sizes = array_keys(self::SIZES);
        $image = Arr::get($design, 'background.image');
        $opacity = Arr::get($design, 'background.opacity');

        return [
            'layout' => $pick('layout', array_keys(self::LAYOUTS)),
            'orientation' => $pick('orientation', self::ORIENTATIONS),
            'paper' => $pick('paper', array_keys(self::PAPERS)),
            'colors' => [
                'primary' => $color('primary'),
                'accent' => $color('accent'),
                'paper' => $color('paper'),
                'ink' => $color('ink'),
            ],
            'fonts' => [
                'heading' => $font('heading'),
                'name' => $font('name'),
                'body' => $font('body'),
            ],
            'sizes' => [
                'title' => $pick('sizes.title', $sizes),
                'name' => $pick('sizes.name', $sizes),
                'body' => $pick('sizes.body', $sizes),
            ],
            'border' => $pick('border', array_keys(self::BORDERS)),
            'background' => [
                'image' => is_string($image) && CertificateAssets::owned($image) ? $image : null,
                'opacity' => is_numeric($opacity) ? max(0, min(100, (int) $opacity)) : (int) $standard['background']['opacity'],
            ],
            'logo' => [
                'show' => $flag('logo.show'),
                'size' => $pick('logo.size', $sizes),
            ],
            'seal' => [
                'show' => $flag('seal.show'),
                'text' => mb_substr(trim((string) (Arr::get($design, 'seal.text') ?? '')), 0, self::LIMITS['seal']),
            ],
            'show' => [
                'qr' => $flag('show.qr'),
                'number' => $flag('show.number'),
                'dates' => $flag('show.dates'),
            ],
        ];
    }

    /**
     * A design's words, complete: every text present and within its limit, and
     * at most {@see self::MAX_SIGNATORIES} signatories, each with a name.
     *
     * @param  array<string, mixed>|null  $content
     * @return array{title: string, subtitle: string, body: string, footer: string, signatories: list<array{name: string, title: string, signature: ?string}>}
     */
    public static function content(?array $content, string $kind): array
    {
        $standard = self::standard($kind)['content'];
        $content ??= [];

        // A text left blank on purpose stays blank (a form sends it as null);
        // only one that is missing altogether takes the standard words.
        $text = function (string $key) use ($content, $standard): string {
            $value = $content[$key] ?? null;

            if (! array_key_exists($key, $content) || ! (is_string($value) || $value === null)) {
                return $standard[$key];
            }

            return mb_substr(trim(str_replace("\r\n", "\n", (string) $value)), 0, self::LIMITS[$key]);
        };

        $signatories = array_key_exists('signatories', $content) && is_array($content['signatories'])
            ? $content['signatories']
            : $standard['signatories'];

        return [
            'title' => $text('title'),
            'subtitle' => $text('subtitle'),
            'body' => $text('body'),
            'footer' => $text('footer'),
            'signatories' => collect($signatories)
                ->filter(fn ($s): bool => is_array($s) && trim((string) ($s['name'] ?? '')) !== '')
                ->take(self::MAX_SIGNATORIES)
                ->map(fn (array $s): array => [
                    'name' => mb_substr(trim((string) $s['name']), 0, self::LIMITS['signatory']),
                    'title' => mb_substr(trim((string) ($s['title'] ?? '')), 0, self::LIMITS['signatory']),
                    'signature' => is_string($s['signature'] ?? null) && CertificateAssets::owned($s['signature']) ? $s['signature'] : null,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * The design and words a saved design prints with.
     *
     * @return array{design: array<string, mixed>, content: array<string, mixed>}
     */
    public static function resolve(CertificateTemplate $template): array
    {
        return [
            'design' => self::design($template->design, $template->kind),
            'content' => self::content($template->content, $template->kind),
        ];
    }

    /** Whether a face may take a role: any face for titles and names, only text faces for paragraphs. */
    public static function fontAllowed(string $font, string $role): bool
    {
        $category = self::FONTS[$font]['category'] ?? null;

        return $category !== null && ($role !== 'body' || in_array($category, self::BODY_CATEGORIES, true));
    }

    /** `#RRGGBB`. */
    public static function isColor(string $value): bool
    {
        return (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', $value);
    }

    /**
     * What the editor offers, in the order it offers it.
     *
     * @return array<string, mixed>
     */
    public static function forEditor(): array
    {
        $list = fn (array $items, callable $map): array => collect($items)->map($map)->values()->all();

        return [
            'kinds' => $list(self::KIND_LABELS, fn (string $label, string $key): array => ['key' => $key, 'label' => $label, 'singular' => self::KIND_SINGULAR[$key]]),
            'layouts' => $list(self::LAYOUTS, fn (array $l, string $key): array => ['key' => $key, ...$l]),
            'fonts' => $list(self::FONTS, fn (array $f, string $key): array => [
                'key' => $key,
                'label' => $f['label'],
                'category' => $f['category'],
                'body' => in_array($f['category'], self::BODY_CATEGORIES, true),
                // The face the editor's menus show it in.
                'css' => isset($f['files']) ? ['family' => 'cert-'.$key, 'url' => asset('fonts/certificates/'.$f['files']['normal'].'.ttf')] : ['family' => $f['system'], 'url' => null],
            ]),
            'palettes' => $list(self::PALETTES, fn (array $p, string $key): array => ['key' => $key, ...$p]),
            'papers' => $list(self::PAPERS, fn (array $p, string $key): array => ['key' => $key, 'label' => $p['label']]),
            'borders' => $list(self::BORDERS, fn (string $label, string $key): array => ['key' => $key, 'label' => $label]),
            'fields' => collect(self::KINDS)->mapWithKeys(fn (string $kind): array => [
                $kind => $list(self::fields($kind), fn (string $label, string $key): array => ['key' => $key, 'label' => $label]),
            ])->all(),
            'standards' => collect(self::KINDS)->mapWithKeys(fn (string $kind): array => [$kind => self::standard($kind)])->all(),
            'limits' => [...self::LIMITS, 'signatories' => self::MAX_SIGNATORIES],
        ];
    }

    /**
     * A layout dressed in a palette and fonts, with the settings every standard
     * shares.
     *
     * @param  array{heading: string, name: string, body: string}  $fonts
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private static function designFor(string $layout, string $palette, array $fonts, array $overrides = []): array
    {
        $colors = Arr::except(self::PALETTES[$palette], 'label');

        return array_replace([
            'layout' => $layout,
            'orientation' => self::LAYOUTS[$layout]['orientation'],
            'paper' => 'a4',
            'colors' => $colors,
            'fonts' => $fonts,
            'sizes' => ['title' => 'md', 'name' => 'md', 'body' => 'md'],
            'border' => self::LAYOUTS[$layout]['border'],
            'background' => ['image' => null, 'opacity' => 12],
            'logo' => ['show' => true, 'size' => 'md'],
            'seal' => ['show' => true, 'text' => ''],
            'show' => ['qr' => true, 'number' => true, 'dates' => true],
        ], $overrides);
    }

    /**
     * The company's own signatory (Company Profile), followed when it changes.
     *
     * @return array{name: string, title: string, signature: null}
     */
    private static function companySignatory(): array
    {
        return ['name' => '{{company_signatory_name}}', 'title' => '{{company_signatory_title}}', 'signature' => null];
    }
}
