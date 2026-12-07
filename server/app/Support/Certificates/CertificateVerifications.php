<?php

namespace App\Support\Certificates;

use App\Models\CertificateVerification;
use App\Models\EmployeeAward;
use App\Models\EmployeeCertification;
use App\Models\OffboardingCase;
use App\Support\Offboarding\OffboardingDocuments;
use App\Support\OrganizationClock;
use App\Support\Tenancy;
use App\Support\Training\TrainingCertificates;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Checking that a certificate is genuine (ADR 0111).
 *
 * Every certificate the system prints carries a code — in words and in a QR
 * code — given the first time it is printed and kept for good. Anybody can
 * open `/verify/{code}`: no sign-in, because the people who check are an
 * employer reading a CV or a client reading a contractor's papers. What they
 * are shown is what the paper itself says, and whether it still stands —
 * valid, expired, or withdrawn by the company — so a doctored or revoked copy
 * gives itself away. A withdrawn certificate shows only that it was withdrawn
 * and by whom, never whose it was.
 *
 * Codes are ten letters and digits from an alphabet with no look-alikes (no 0
 * and O, no 1, I and L), printed as two groups of five.
 */
final class CertificateVerifications
{
    /** The code a sample certificate shows: no certificate has it. */
    public const SAMPLE = 'XXXXXXXXXX';

    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const LENGTH = 10;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The code of a record's certificate, given the first time it is asked for.
     */
    public static function codeFor(string $kind, int $subjectId): string
    {
        $existing = CertificateVerification::query()->where('kind', $kind)->where('subject_id', $subjectId)->value('code');

        if (is_string($existing)) {
            return $existing;
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = self::generate();

            try {
                CertificateVerification::create(['kind' => $kind, 'subject_id' => $subjectId, 'code' => $code]);

                return $code;
            } catch (UniqueConstraintViolationException) {
                // Another request gave this record its code first, or (far less
                // likely) the code is taken: use theirs, or draw again.
                $existing = CertificateVerification::query()->where('kind', $kind)->where('subject_id', $subjectId)->value('code');

                if (is_string($existing)) {
                    return $existing;
                }
            }
        }

        throw new \RuntimeException('Could not give the certificate a verification code.');
    }

    /** The address a code is checked at. */
    public static function url(string $code): string
    {
        return route('certificates.verify', ['code' => self::display($code)]);
    }

    /** "ABCDE-FGHJK". */
    public static function display(string $code): string
    {
        return substr($code, 0, 5).'-'.substr($code, 5);
    }

    /** What someone typed, as a stored code: capitals, no dashes or spaces. */
    public static function normalize(string $input): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($input));
    }

    /**
     * What a code stands for, for the public check — null when no certificate
     * has it.
     *
     * @return array{status: string, kind: string, code: string, company: array{name: string, logo: ?string}, holder: ?string, title: ?string, facts: list<array{label: string, value: string}>}|null
     */
    public function check(string $input): ?array
    {
        $code = self::normalize($input);

        if (strlen($code) !== self::LENGTH || $code === self::SAMPLE) {
            return null;
        }

        $verification = CertificateVerification::withoutGlobalScopes()->with('organization')->where('code', $code)->first();
        $organization = $verification?->organization;

        if ($verification === null || $organization === null) {
            return null;
        }

        return $this->tenancy->runFor($organization, function () use ($verification, $organization): array {
            $found = match ($verification->kind) {
                'training' => $this->training($verification->subject_id),
                'award' => $this->award($verification->subject_id),
                'employment' => $this->employment($verification->subject_id),
                default => null,
            };

            $result = [
                'status' => 'withdrawn',
                'kind' => CertificateCatalogue::KIND_SINGULAR[$verification->kind] ?? 'certificate',
                'code' => self::display($verification->code),
                'company' => ['name' => (string) ($organization->legal_name ?: $organization->name), 'logo' => $organization->logo_url],
                'holder' => null,
                'title' => null,
                'facts' => [],
            ];

            return $found === null ? $result : [...$result, ...$found];
        });
    }

    /**
     * @return array{status: string, holder: ?string, title: string, facts: list<array{label: string, value: string}>}|null
     */
    private function training(int $id): ?array
    {
        $certificate = EmployeeCertification::query()->fromTraining()
            ->with(['employee' => fn ($q) => $q->withTrashed()])
            ->find($id);

        if ($certificate === null) {
            return null;
        }

        $standing = TrainingCertificates::standing($certificate);

        return [
            'status' => $standing === 'expired' ? 'expired' : 'valid',
            'holder' => $certificate->employee?->full_name,
            'title' => $certificate->name,
            'facts' => self::facts([
                'Certificate no.' => $certificate->certificate_no,
                'Given by' => $certificate->issuer,
                'Issued' => self::date($certificate->issued_date),
                'Valid until' => $certificate->expiry_date ? self::date($certificate->expiry_date) : 'Does not expire',
            ]),
        ];
    }

    /**
     * @return array{status: string, holder: ?string, title: string, facts: list<array{label: string, value: string}>}|null
     */
    private function award(int $id): ?array
    {
        $award = EmployeeAward::query()
            ->with(['employee' => fn ($q) => $q->withTrashed(), 'awardType'])
            ->find($id);

        if ($award === null) {
            return null;
        }

        return [
            'status' => 'valid',
            'holder' => $award->employee?->full_name,
            'title' => $award->awardType?->name ?? 'Award',
            'facts' => self::facts([
                'Certificate no.' => $award->certificate_no,
                'Awarded' => self::date($award->awarded_on),
            ]),
        ];
    }

    /**
     * @return array{status: string, holder: ?string, title: string, facts: list<array{label: string, value: string}>}|null
     */
    private function employment(int $id): ?array
    {
        $case = OffboardingCase::query()
            ->with(['employee' => fn ($q) => $q->withTrashed()->with('position:id,title')])
            ->find($id);

        // An exit reopened after its certificate was issued no longer stands.
        if ($case === null || ! OffboardingDocuments::certificateReady($case)) {
            return null;
        }

        return [
            'status' => 'valid',
            'holder' => $case->employee?->full_name,
            'title' => 'Certificate of Employment',
            'facts' => self::facts([
                'Certificate no.' => $case->certificate_no,
                'Position' => $case->employee?->position?->title,
                'Employed from' => self::date($case->employee?->date_hired),
                'Employed until' => self::date($case->last_working_day ?? ($case->completed_at ? OrganizationClock::local($case->completed_at) : null)),
            ]),
        ];
    }

    /**
     * @param  array<string, string|null>  $facts
     * @return list<array{label: string, value: string}>
     */
    private static function facts(array $facts): array
    {
        return collect($facts)
            ->filter(fn (?string $value): bool => filled($value))
            ->map(fn (string $value, string $label): array => ['label' => $label, 'value' => $value])
            ->values()
            ->all();
    }

    /** A calendar date as printed: "December 7, 2026". */
    private static function date(?CarbonInterface $date): ?string
    {
        return $date?->format('F j, Y');
    }

    private static function generate(): string
    {
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
