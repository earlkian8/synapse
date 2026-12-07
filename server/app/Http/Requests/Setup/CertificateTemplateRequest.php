<?php

namespace App\Http\Requests\Setup;

use App\Models\CertificateTemplate;
use App\Support\Certificates\CertificateAssets;
use App\Support\Certificates\CertificateCatalogue;
use App\Support\Certificates\CertificateText;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create or update a certificate design (Company Setup → Certificates, ADR
 * 0111): its name, whether it is the default for its kind, how it looks and
 * what it says. Every choice must be one {@see CertificateCatalogue} offers,
 * every picture one of the company's own, and every `{{field}}` in its words
 * one the kind can fill. The kind is chosen when the design is made and never
 * changes.
 */
class CertificateTemplateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'kind' => [Rule::requiredIf(fn (): bool => $this->template() === null), Rule::in(CertificateCatalogue::KINDS)],
            'is_default' => ['boolean'],
            ...self::designRules(),
            // A design on the company's own artwork is nothing without it.
            'design.artwork.image' => ['nullable', 'required_if:design.layout,artwork', 'string', self::ownPicture()],
        ];
    }

    /**
     * The rules for a design's look and words, shared with the preview.
     *
     * @return array<string, mixed>
     */
    public static function designRules(): array
    {
        $fonts = array_keys(CertificateCatalogue::FONTS);
        $bodyFonts = array_keys(array_filter(CertificateCatalogue::FONTS, fn (array $f): bool => in_array($f['category'], CertificateCatalogue::BODY_CATEGORIES, true)));
        $sizes = array_keys(CertificateCatalogue::SIZES);
        $color = ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $limits = CertificateCatalogue::LIMITS;

        return [
            'design' => ['required', 'array'],
            'design.layout' => ['required', Rule::in(array_keys(CertificateCatalogue::LAYOUTS))],
            'design.orientation' => ['required', Rule::in(CertificateCatalogue::ORIENTATIONS)],
            'design.paper' => ['required', Rule::in(array_keys(CertificateCatalogue::PAPERS))],
            'design.colors' => ['required', 'array'],
            'design.colors.primary' => $color,
            'design.colors.accent' => $color,
            'design.colors.paper' => $color,
            'design.colors.ink' => $color,
            'design.fonts' => ['required', 'array'],
            'design.fonts.heading' => ['required', Rule::in($fonts)],
            'design.fonts.name' => ['required', Rule::in($fonts)],
            'design.fonts.body' => ['required', Rule::in($bodyFonts)],
            'design.sizes' => ['required', 'array'],
            'design.sizes.title' => ['required', Rule::in($sizes)],
            'design.sizes.name' => ['required', Rule::in($sizes)],
            'design.sizes.body' => ['required', Rule::in($sizes)],
            'design.border' => ['required', Rule::in(array_keys(CertificateCatalogue::BORDERS))],
            'design.background' => ['required', 'array'],
            'design.background.image' => ['nullable', 'string', self::ownPicture()],
            'design.background.opacity' => ['required', 'integer', 'min:0', 'max:100'],
            'design.logo' => ['required', 'array'],
            'design.logo.show' => ['required', 'boolean'],
            'design.logo.size' => ['required', Rule::in($sizes)],
            'design.seal' => ['required', 'array'],
            'design.seal.show' => ['required', 'boolean'],
            'design.seal.text' => ['nullable', 'string', 'max:'.$limits['seal']],
            'design.show' => ['required', 'array'],
            'design.show.qr' => ['required', 'boolean'],
            'design.show.number' => ['required', 'boolean'],
            'design.show.dates' => ['required', 'boolean'],
            'design.artwork' => ['sometimes', 'array'],
            'design.artwork.image' => ['nullable', 'string', self::ownPicture()],
            'design.artwork.elements' => ['sometimes', 'array:'.implode(',', array_keys(CertificateCatalogue::ARTWORK_ELEMENTS))],
            'design.artwork.elements.*' => ['array'],
            'design.artwork.elements.*.show' => ['sometimes', 'boolean'],
            'design.artwork.elements.*.x' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'design.artwork.elements.*.y' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'design.artwork.elements.*.w' => ['sometimes', 'numeric', 'min:'.CertificateCatalogue::ARTWORK_MIN_BOX, 'max:100'],
            'design.artwork.elements.*.h' => ['sometimes', 'numeric', 'min:'.CertificateCatalogue::ARTWORK_MIN_BOX, 'max:100'],
            'design.artwork.elements.*.font' => ['sometimes', Rule::in($fonts)],
            'design.artwork.elements.body.font' => ['sometimes', Rule::in($bodyFonts)],
            'design.artwork.elements.*.size' => ['sometimes', 'numeric', 'min:'.CertificateCatalogue::ARTWORK_SIZE['min'], 'max:'.CertificateCatalogue::ARTWORK_SIZE['max']],
            'design.artwork.elements.*.color' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design.artwork.elements.*.align' => ['sometimes', Rule::in(CertificateCatalogue::ALIGNS)],
            'design.artwork.elements.*.valign' => ['sometimes', Rule::in(CertificateCatalogue::VALIGNS)],
            'design.artwork.elements.*.bold' => ['sometimes', 'boolean'],

            'content' => ['required', 'array'],
            'content.title' => ['required', 'string', 'max:'.$limits['title']],
            'content.subtitle' => ['nullable', 'string', 'max:'.$limits['subtitle']],
            'content.body' => ['nullable', 'string', 'max:'.$limits['body']],
            'content.footer' => ['nullable', 'string', 'max:'.$limits['footer']],
            'content.signatories' => ['present', 'array', 'max:'.CertificateCatalogue::MAX_SIGNATORIES],
            'content.signatories.*.name' => ['required', 'string', 'max:'.$limits['signatory']],
            'content.signatories.*.title' => ['nullable', 'string', 'max:'.$limits['signatory']],
            'content.signatories.*.signature' => ['nullable', 'string', self::ownPicture()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'design.colors.*.regex' => 'Pick a colour, or type one as #RRGGBB.',
            'design.fonts.body.in' => 'Paragraphs need a text face: a serif or a sans.',
            'design.artwork.image.required_if' => 'Upload your artwork, or choose another layout.',
            'design.artwork.elements.body.font.in' => 'The body needs a text face: a serif or a sans.',
            'design.artwork.elements.*.size.*' => 'Set a size between '.CertificateCatalogue::ARTWORK_SIZE['min'].' and '.CertificateCatalogue::ARTWORK_SIZE['max'].' points.',
            'design.artwork.elements.*.color.regex' => 'Pick a colour, or type one as #RRGGBB.',
            'content.title.required' => 'Give the certificate a title.',
            'content.signatories.max' => 'A certificate can have at most '.CertificateCatalogue::MAX_SIGNATORIES.' signatories.',
            'content.signatories.*.name.required' => 'Give each signatory a name, or remove them.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'content.subtitle' => 'line before the name',
            'content.body' => 'body',
            'content.footer' => 'small print',
            'design.seal.text' => 'seal text',
        ];
    }

    /**
     * Every `{{field}}` the words name must be one the kind fills.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $kind = $this->template()?->kind ?? $this->input('kind');

            if (! in_array($kind, CertificateCatalogue::KINDS, true)) {
                return;
            }

            self::checkFields($validator, $kind, (array) $this->input('content', []));
        }];
    }

    /**
     * Flag each text that names a field its kind cannot fill.
     *
     * @param  array<string, mixed>  $content
     */
    public static function checkFields(Validator $validator, string $kind, array $content): void
    {
        $known = array_keys(CertificateCatalogue::fields($kind));
        $texts = ['content.title' => $content['title'] ?? '', 'content.subtitle' => $content['subtitle'] ?? '', 'content.body' => $content['body'] ?? '', 'content.footer' => $content['footer'] ?? ''];

        foreach ((array) ($content['signatories'] ?? []) as $i => $signatory) {
            $texts["content.signatories.{$i}.name"] = is_array($signatory) ? ($signatory['name'] ?? '') : '';
            $texts["content.signatories.{$i}.title"] = is_array($signatory) ? ($signatory['title'] ?? '') : '';
        }

        foreach ($texts as $key => $text) {
            $unknown = is_string($text) ? CertificateText::unknownFields($text, $known) : [];

            if ($unknown !== []) {
                $list = implode(', ', array_map(fn (string $f): string => '{{'.$f.'}}', $unknown));
                $validator->errors()->add($key, "{$list} isn’t a field this certificate can fill. Insert one from the list under the text.");
            }
        }
    }

    /**
     * A picture uploaded for this company's designs.
     */
    private static function ownPicture(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && ! CertificateAssets::owned($value)) {
                $fail('That picture isn’t one of this company’s. Upload it again.');
            }
        };
    }

    private function template(): ?CertificateTemplate
    {
        $template = $this->route('certificateTemplate');

        return $template instanceof CertificateTemplate ? $template : null;
    }
}
