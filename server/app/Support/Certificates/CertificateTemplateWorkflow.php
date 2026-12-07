<?php

namespace App\Support\Certificates;

use App\Http\Requests\Setup\CertificateTemplateRequest;
use App\Models\CertificateTemplate;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Everything that changes a company's certificate designs (ADR 0111): make,
 * edit, copy, choose the default, archive, restore and delete.
 *
 * A design is stored complete — its look and words made whole by
 * {@see CertificateCatalogue} — so what was saved is what prints. Validation is
 * {@see CertificateTemplateRequest}. One design of each kind is the default:
 * the first one a company makes becomes it, and making another the default
 * hands it over. A design that is archived or deleted stops being the default
 * and stops being anyone's choice, so those certificates print with the
 * default again; certificates already issued keep everything they say.
 *
 * Pictures a design no longer points at — and no other design does — are
 * deleted when it is saved or deleted ({@see CertificateAssets::prune()}).
 */
class CertificateTemplateWorkflow
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $by = null): CertificateTemplate
    {
        $kind = $data['kind'];

        return DB::transaction(function () use ($data, $kind, $by): CertificateTemplate {
            $template = CertificateTemplate::create([
                'kind' => $kind,
                'name' => $data['name'],
                'design' => CertificateCatalogue::design($data['design'], $kind),
                'content' => CertificateCatalogue::content($data['content'], $kind),
                'is_default' => false,
                'created_by' => $by?->id,
            ]);

            $first = ! CertificateTemplate::query()->ofKind($kind)->whereKeyNot($template->id)->where('is_default', true)->exists();

            if (($data['is_default'] ?? false) || $first) {
                $this->assignDefault($template);
            }

            $this->log('created', "Created the certificate design \"{$template->name}\"", $template);

            return $template;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CertificateTemplate $template, array $data): CertificateTemplate
    {
        $before = CertificateAssets::referenced($template->design, $template->content);

        DB::transaction(function () use ($template, $data): void {
            $template->update([
                'name' => $data['name'],
                'design' => CertificateCatalogue::design($data['design'], $template->kind),
                'content' => CertificateCatalogue::content($data['content'], $template->kind),
            ]);

            if (array_key_exists('is_default', $data)) {
                $data['is_default'] ? $this->assignDefault($template) : $template->forceFill(['is_default' => false])->save();
            }
        });

        $this->prune($before);
        $this->log('updated', "Updated the certificate design \"{$template->name}\"", $template);

        return $template;
    }

    /**
     * A copy to start a new design from — never the default.
     */
    public function duplicate(CertificateTemplate $template, ?User $by = null): CertificateTemplate
    {
        $copy = CertificateTemplate::create([
            'kind' => $template->kind,
            'name' => mb_substr($template->name.' (copy)', 0, 120),
            'design' => $template->design,
            'content' => $template->content,
            'is_default' => false,
            'created_by' => $by?->id,
        ]);

        $this->log('created', "Copied the certificate design \"{$template->name}\" as \"{$copy->name}\"", $copy);

        return $copy;
    }

    public function makeDefault(CertificateTemplate $template): void
    {
        DB::transaction(fn () => $this->assignDefault($template));

        $this->log('updated', "Made \"{$template->name}\" the default design for ".CertificateCatalogue::KIND_LABELS[$template->kind], $template);
    }

    /**
     * Archive a design. It stops being the default, and the programs and award
     * types that chose it print with the default.
     */
    public function archive(CertificateTemplate $template): void
    {
        $name = $template->name;

        DB::transaction(function () use ($template): void {
            $template->forceFill(['is_default' => false])->save();
            $template->delete();
        });

        $this->log('archived', "Archived the certificate design \"{$name}\"", null, $name);
    }

    public function restore(CertificateTemplate $template): void
    {
        $template->restore();

        $this->log('restored', "Restored the certificate design \"{$template->name}\"", $template);
    }

    /**
     * Delete a design for good. Certificates made with it print with the
     * default; the ones already issued keep what they say.
     */
    public function forceDelete(CertificateTemplate $template): void
    {
        $name = $template->name;
        $before = CertificateAssets::referenced($template->design, $template->content);

        $template->forceDelete();

        $this->prune($before);
        $this->log('deleted', "Permanently deleted the certificate design \"{$name}\"", null, $name);
    }

    private function assignDefault(CertificateTemplate $template): void
    {
        CertificateTemplate::query()->ofKind($template->kind)->whereKeyNot($template->id)
            ->where('is_default', true)
            ->update(['is_default' => false]);

        $template->forceFill(['is_default' => true])->save();
    }

    /**
     * Delete the pictures in `$before` that no design of the company — archived
     * ones included — points at any more.
     *
     * @param  list<string>  $before
     */
    private function prune(array $before): void
    {
        if ($before === []) {
            return;
        }

        $inUse = CertificateTemplate::withTrashed()->get(['design', 'content'])
            ->flatMap(fn (CertificateTemplate $t): array => CertificateAssets::referenced($t->design, $t->content))
            ->unique()
            ->values()
            ->all();

        CertificateAssets::prune($before, $inUse);
    }

    private function log(string $event, string $description, ?CertificateTemplate $subject, ?string $label = null): void
    {
        ActivityLogger::log(
            event: $event,
            description: $description,
            subject: $subject,
            logName: 'company-setup',
            subjectLabel: $label ?? $subject?->name,
        );
    }
}
