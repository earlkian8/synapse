<?php

namespace App\Http\Requests\Setup;

use App\Support\Certificates\CertificateCatalogue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A design as it stands in the editor, to preview (ADR 0111). Deliberately
 * lenient: the preview follows every keystroke, including the ones that leave
 * the design half-finished, and {@see CertificateCatalogue} fills whatever is
 * missing or not a choice it offers — so only the shape is checked here, and
 * the size, so a preview cannot be made to carry more than a design can.
 */
class CertificatePreviewRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $limits = CertificateCatalogue::LIMITS;

        return [
            'kind' => ['required', Rule::in(CertificateCatalogue::KINDS)],
            'design' => ['nullable', 'array'],
            'content' => ['nullable', 'array'],
            'content.title' => ['nullable', 'string', 'max:'.$limits['title']],
            'content.subtitle' => ['nullable', 'string', 'max:'.$limits['subtitle']],
            'content.body' => ['nullable', 'string', 'max:'.$limits['body']],
            'content.footer' => ['nullable', 'string', 'max:'.$limits['footer']],
            'content.signatories' => ['nullable', 'array', 'max:'.CertificateCatalogue::MAX_SIGNATORIES],
        ];
    }
}
