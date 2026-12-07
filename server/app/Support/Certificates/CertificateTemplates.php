<?php

namespace App\Support\Certificates;

use App\Models\AwardType;
use App\Models\CertificateTemplate;
use App\Models\TrainingProgram;

/**
 * Which design a certificate prints with (ADR 0111): the one its training
 * program or award type chose; else the company's default for the kind; else
 * the kind's standard design, which every company has without saving anything.
 * A chosen design that has since been archived is passed over.
 */
final class CertificateTemplates
{
    public static function forProgram(?TrainingProgram $program): CertificateTemplate
    {
        return self::chosen('training', self::choice($program)) ?? self::defaultFor('training');
    }

    public static function forAwardType(?AwardType $type): CertificateTemplate
    {
        return self::chosen('award', self::choice($type)) ?? self::defaultFor('award');
    }

    /**
     * The company's default design of a kind, or the kind's standard.
     */
    public static function defaultFor(string $kind): CertificateTemplate
    {
        return CertificateTemplate::query()->ofKind($kind)->where('is_default', true)->first() ?? self::standard($kind);
    }

    /**
     * The kind's standard design, unsaved — what a company prints with until it
     * makes a design of its own.
     */
    public static function standard(string $kind): CertificateTemplate
    {
        $standard = CertificateCatalogue::standard($kind);

        return (new CertificateTemplate)->forceFill([
            'kind' => $kind,
            'name' => 'Standard',
            'design' => $standard['design'],
            'content' => $standard['content'],
            'is_default' => true,
        ]);
    }

    /**
     * The designs of a kind to choose from on a program or an award type.
     *
     * @return list<array{id: int, name: string, is_default: bool}>
     */
    public static function options(string $kind): array
    {
        return CertificateTemplate::query()->ofKind($kind)->libraryOrder()->get(['id', 'name', 'is_default'])
            ->map(fn (CertificateTemplate $t): array => ['id' => $t->id, 'name' => $t->name, 'is_default' => $t->is_default])
            ->all();
    }

    /**
     * The design a program or award type chose. Read from the row itself when
     * the record was loaded without that column — a list that selects only
     * what it shows would otherwise read as "none chosen".
     */
    private static function choice(TrainingProgram|AwardType|null $owner): ?int
    {
        if ($owner === null) {
            return null;
        }

        if (array_key_exists('certificate_template_id', $owner->getAttributes())) {
            return $owner->certificate_template_id;
        }

        $id = $owner->newQueryWithoutScopes()->whereKey($owner->getKey())->value('certificate_template_id');

        return $id === null ? null : (int) $id;
    }

    private static function chosen(string $kind, ?int $id): ?CertificateTemplate
    {
        return $id === null ? null : CertificateTemplate::query()->ofKind($kind)->find($id);
    }
}
