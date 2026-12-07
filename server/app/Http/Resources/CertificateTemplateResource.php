<?php

namespace App\Http\Resources;

use App\Models\CertificateTemplate;
use App\Support\Certificates\CertificateAssets;
use App\Support\Certificates\CertificateCatalogue;
use App\Support\Files\Uploads;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A certificate design (ADR 0111), complete — its look and words made whole by
 * {@see CertificateCatalogue}, whatever it was saved with — with where it is
 * used and the links its pictures are shown by.
 *
 * @mixin CertificateTemplate
 */
class CertificateTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $resolved = CertificateCatalogue::resolve($this->resource);
        $trashed = $this->trashed();

        return [
            'id' => $this->id,
            'hashid' => $this->hashid,
            'kind' => $this->kind,
            'kind_label' => CertificateCatalogue::KIND_SINGULAR[$this->kind] ?? $this->kind,
            'name' => $this->name,
            'is_default' => (bool) $this->is_default,
            'design' => $resolved['design'],
            'content' => $resolved['content'],

            // The pictures it points at, by path, as links the editor can show.
            'assets' => collect(CertificateAssets::referenced($resolved['design'], $resolved['content']))
                ->mapWithKeys(fn (string $path): array => [$path => Uploads::url($path)])
                ->all(),

            // Who chose it, so archiving it says what it would affect.
            'programs_count' => (int) ($this->training_programs_count ?? 0),
            'award_types_count' => (int) ($this->award_types_count ?? 0),

            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->full_name),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'is_archived' => $trashed,

            // The page itself, to show as a thumbnail.
            'sheet_url' => $trashed ? null : route('setup.certificates.sheet', $this->resource),
        ];
    }
}
