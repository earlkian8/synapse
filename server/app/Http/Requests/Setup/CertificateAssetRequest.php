<?php

namespace App\Http\Requests\Setup;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A picture for a certificate design (ADR 0111): a signature or the page's
 * background. A raster image the PDF renderer draws, up to 4 MB.
 */
class CertificateAssetRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp', 'max:4096', 'dimensions:max_width=8000,max_height=8000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimes' => 'Use a PNG, JPG or WebP picture.',
            'file.mimetypes' => 'Use a PNG, JPG or WebP picture.',
            'file.max' => 'Use a picture under 4 MB.',
        ];
    }
}
