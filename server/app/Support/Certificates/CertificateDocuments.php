<?php

namespace App\Support\Certificates;

use App\Models\CertificateTemplate;
use App\Models\Employee;
use App\Models\EmployeeAward;
use App\Models\EmployeeCertification;
use App\Models\OffboardingCase;
use App\Models\User;
use App\Support\Awards\AwardCertificates;
use App\Support\Documents\DocumentRenderer;
use App\Support\Offboarding\OffboardingDocuments;
use App\Support\OrganizationClock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * The certificate a record prints as (ADR 0111): which design, and what each of
 * its merge fields says for this person — for a training certificate, an award
 * and an exit's Certificate of Employment, and with sample values for a
 * design's preview.
 *
 * The facts come from the record as it stands — a certificate records what was
 * earned, so the program's name is the certificate's own, frozen when it was
 * issued — while the look comes from the design in use today: changing a design
 * changes how every certificate made with it prints, never what it says.
 */
final class CertificateDocuments
{
    public function __construct(
        private readonly DocumentRenderer $documents,
        private readonly AwardCertificates $awards,
    ) {}

    /**
     * A training certificate.
     */
    public function training(EmployeeCertification $certificate): PrintableCertificate
    {
        $certificate->loadMissing([
            'employee' => fn ($q) => $q->withTrashed()->with(['department:id,name', 'position:id,title']),
            'enrollment.program' => fn ($q) => $q->withTrashed(),
        ]);

        $enrollment = $certificate->enrollment;
        $template = CertificateTemplates::forProgram($enrollment?->program);
        $completed = $enrollment?->completed_at ? OrganizationClock::local($enrollment->completed_at) : $certificate->issued_date;
        $score = $enrollment?->score;

        return $this->printable($template, [
            ...$this->person($certificate->employee),
            'certificate_no' => $certificate->certificate_no,
            'issue_date' => self::date($certificate->issued_date),
            'program_name' => $certificate->name,
            'issuer' => $certificate->issuer,
            'completion_date' => self::date($completed),
            'valid_until' => $certificate->expiry_date ? self::date($certificate->expiry_date) : 'No expiry',
            'score' => $score === null ? null : rtrim(rtrim(number_format((float) $score, 2, '.', ''), '0'), '.'),
        ], CertificateVerifications::codeFor('training', $certificate->id), 'certificate', $certificate->employee, $certificate->certificate_no);
    }

    /**
     * An award's certificate, numbered the first time it is issued.
     */
    public function award(EmployeeAward $award, ?User $by = null, string $channel = ''): PrintableCertificate
    {
        $award->loadMissing([
            'employee' => fn ($q) => $q->withTrashed()->with(['department:id,name', 'position:id,title']),
            'awardType',
        ]);

        $this->awards->issue($award, $by, $channel);

        $type = $award->awardType;

        return $this->printable(CertificateTemplates::forAwardType($type), [
            ...$this->person($award->employee),
            'certificate_no' => $award->certificate_no,
            'issue_date' => self::date($award->awarded_on),
            'award_name' => $type?->name ?? 'Award',
            'award_date' => self::date($award->awarded_on),
            'citation' => $award->reason,
            'points' => $type?->points ? (string) $type->points : null,
        ], CertificateVerifications::codeFor('award', $award->id), 'award-certificate', $award->employee, $award->certificate_no);
    }

    /**
     * An exit's Certificate of Employment. It is numbered by
     * {@see OffboardingDocuments}, which issues it.
     */
    public function employment(OffboardingCase $case): PrintableCertificate
    {
        $case->loadMissing([
            'employee' => fn ($q) => $q->withTrashed()->with(['department:id,name', 'position:id,title']),
        ]);

        $issued = CarbonImmutable::parse(OrganizationClock::today());
        $hired = $case->employee?->date_hired;
        $last = $case->last_working_day ?? ($case->completed_at ? OrganizationClock::local($case->completed_at) : null);

        return $this->printable(CertificateTemplates::defaultFor('employment'), [
            ...$this->person($case->employee),
            'certificate_no' => $case->certificate_no,
            'issue_date' => self::date($issued),
            'date_hired' => self::date($hired) ?? 'the date of hire',
            'last_day' => self::date($last),
            'employment_type' => $case->employee?->employment_type ? Str::of($case->employee->employment_type)->replace('_', '-')->title()->toString() : null,
            'tenure' => $hired && $last ? self::tenure($hired, $last) : null,
            'issue_day' => $issued->format('jS'),
            'issue_month_year' => $issued->format('F Y'),
        ], CertificateVerifications::codeFor('employment', $case->id), 'certificate-of-employment', $case->employee, $case->certificate_no);
    }

    /**
     * A design filled with sample values, for its preview: an invented person,
     * the company's own details.
     *
     * @param  array<string, mixed>|null  $design
     * @param  array<string, mixed>|null  $content
     */
    public function sample(string $kind, ?array $design, ?array $content): PrintableCertificate
    {
        $company = $this->company();
        $today = CarbonImmutable::parse(OrganizationClock::today());
        $year = $today->year;

        $values = [
            ...$company,
            'recipient_name' => 'Maria Clara Santos',
            'recipient_first_name' => 'Maria',
            'employee_no' => 'EMP-0142',
            'position' => 'Senior Accountant',
            'department' => 'Finance',
            'issue_date' => self::date($today),
            ...match ($kind) {
                'award' => [
                    'certificate_no' => "AW-{$year}-00007",
                    'award_name' => 'Employee of the Year',
                    'award_date' => self::date($today),
                    'citation' => 'For leading the year-end close two weeks ahead of schedule, and teaching the team how.',
                    'points' => '500',
                ],
                'employment' => [
                    'certificate_no' => "COE-{$year}-00015",
                    'date_hired' => self::date($today->subYears(5)->subMonths(3)),
                    'last_day' => self::date($today->subDays(3)),
                    'employment_type' => 'Regular',
                    'tenure' => '5 years and 3 months',
                    'issue_day' => $today->format('jS'),
                    'issue_month_year' => $today->format('F Y'),
                ],
                default => [
                    'certificate_no' => "TC-{$year}-00042",
                    'program_name' => 'Occupational Safety and Health',
                    'issuer' => $company['company_name'],
                    'completion_date' => self::date($today),
                    'valid_until' => self::date($today->addYears(2)),
                    'score' => '94',
                ],
            },
        ];

        return new PrintableCertificate(
            kind: $kind,
            design: CertificateCatalogue::design($design, $kind),
            content: CertificateCatalogue::content($content, $kind),
            values: $values,
            code: null,
            filename: 'sample-'.Str::slug(CertificateCatalogue::KIND_SINGULAR[$kind]).'.pdf',
            sample: true,
        );
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function printable(CertificateTemplate $template, array $values, string $code, string $prefix, ?Employee $employee, ?string $number): PrintableCertificate
    {
        $resolved = CertificateCatalogue::resolve($template);

        return new PrintableCertificate(
            kind: $template->kind,
            design: $resolved['design'],
            content: $resolved['content'],
            values: [...$this->company(), ...$values],
            code: $code,
            filename: collect([$prefix, Str::slug($employee?->full_name ?? 'employee'), Str::lower((string) $number)])->filter()->implode('-').'.pdf',
        );
    }

    /**
     * What a certificate says about its holder.
     *
     * @return array<string, string|null>
     */
    private function person(?Employee $employee): array
    {
        return [
            'recipient_name' => $employee?->full_name,
            'recipient_first_name' => $employee?->first_name,
            'employee_no' => $employee?->employee_no,
            'position' => $employee?->position?->title,
            'department' => $employee?->department?->name,
        ];
    }

    /**
     * What a certificate says about the company.
     *
     * @return array<string, string|null>
     */
    private function company(): array
    {
        $company = $this->documents->letterhead();

        return [
            'company_name' => $company['name'],
            'company_legal_name' => $company['legal_name'],
            'company_address' => $company['address'],
            'company_signatory_name' => $company['signatory_name'],
            'company_signatory_title' => $company['signatory_name'] ? ($company['signatory_title'] ?: 'Authorized signatory') : $company['signatory_title'],
        ];
    }

    /** "5 years and 3 months", "11 months", "2 years". */
    private static function tenure(CarbonInterface $from, CarbonInterface $to): ?string
    {
        if ($to->lessThan($from)) {
            return null;
        }

        $months = (int) $from->diffInMonths($to);
        $years = intdiv($months, 12);
        $rest = $months % 12;

        $parts = array_filter([
            $years > 0 ? $years.' '.Str::plural('year', $years) : null,
            $rest > 0 ? $rest.' '.Str::plural('month', $rest) : null,
        ]);

        return $parts === [] ? 'less than a month' : implode(' and ', $parts);
    }

    /** "December 7, 2026", held together so a line never breaks inside it. */
    private static function date(?CarbonInterface $date): ?string
    {
        return $date === null ? null : str_replace(' ', "\u{00A0}", $date->format('F j, Y'));
    }
}
