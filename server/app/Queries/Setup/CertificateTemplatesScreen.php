<?php

namespace App\Queries\Setup;

use App\Http\Resources\CertificateTemplateResource;
use App\Models\CertificateTemplate;
use App\Support\Certificates\CertificateCatalogue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Company Setup → Certificates (ADR 0111): the company's certificate designs,
 * by kind — training, awards and employment — with the default of each, the
 * standard design a kind prints with until the company makes one, and the
 * archived designs.
 */
class CertificateTemplatesScreen implements SetupScreen
{
    public function toArray(Request $request): array
    {
        return [
            'designs' => CertificateTemplateResource::collection($this->listing()->get())->resolve($request),
            'archivedDesigns' => CertificateTemplateResource::collection($this->listing()->onlyTrashed()->get())->resolve($request),
            'kinds' => collect(CertificateCatalogue::KINDS)->map(fn (string $kind): array => [
                'key' => $kind,
                'label' => CertificateCatalogue::KIND_LABELS[$kind],
                'singular' => CertificateCatalogue::KIND_SINGULAR[$kind],
                'standard_url' => route('setup.certificates.standard', $kind),
            ])->all(),
            'can' => ['manage' => $request->user()->can('setup.certificates.manage')],
        ];
    }

    /**
     * @return Builder<CertificateTemplate>
     */
    private function listing(): Builder
    {
        return CertificateTemplate::query()
            ->with('creator:id,first_name,middle_name,last_name,suffix')
            ->withCount(['trainingPrograms', 'awardTypes'])
            ->libraryOrder();
    }
}
