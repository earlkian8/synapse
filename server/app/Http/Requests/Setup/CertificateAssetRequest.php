<?php

namespace App\Http\Requests\Setup;

use App\Support\Certificates\CertificateAssets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A picture for a certificate design (ADR 0111): a signature, the page's
 * background, or the company's own artwork — the whole certificate as one
 * picture. A raster image the PDF renderer draws: up to 4 MB, or for artwork,
 * which is a full page meant to print sharp, up to 20 MB.
 */
class CertificateAssetRequest extends FormRequest
{
    /** The largest artwork, in kilobytes. */
    public const ARTWORK_KB = 20480;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $artwork = $this->input('purpose') === 'artwork';

        return [
            'purpose' => ['nullable', Rule::in(CertificateAssets::PURPOSES)],
            'file' => [
                'required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp',
                'max:'.($artwork ? self::ARTWORK_KB : 4096),
                $artwork ? 'dimensions:min_width=400,min_height=400,max_width=9000,max_height=9000' : 'dimensions:max_width=8000,max_height=8000',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $artwork = $this->input('purpose') === 'artwork';

        return [
            'file.mimes' => 'Use a PNG, JPG or WebP picture.',
            'file.mimetypes' => 'Use a PNG, JPG or WebP picture.',
            'file.max' => $artwork ? 'Use a picture under 20 MB. Exporting it as a JPG usually brings it well under.' : 'Use a picture under 4 MB.',
            'file.dimensions' => $artwork
                ? 'Use a picture between 400 and 9,000 pixels on each side. For print, about 3,500 pixels across is ideal.'
                : 'Use a picture under 8,000 pixels on each side.',
        ];
    }
}
