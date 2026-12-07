<?php

namespace App\Http\Controllers\Awards;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAward;
use App\Support\Awards\AwardCertificates;
use App\Support\Certificates\CertificateDocuments;
use App\Support\Certificates\CertificateRenderer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * An award's certificate (ADR 0111), in the design its award type prints with:
 * on screen, and as a PDF to download and print. Whoever may see the awards
 * can open one, and so can its recipient; anyone else is told it isn't there,
 * as is anyone asking for one whose type gives none. The first time it is
 * opened it is numbered, and that is recorded ({@see AwardCertificates}).
 */
class AwardCertificateController extends Controller
{
    public function __construct(
        private readonly CertificateDocuments $documents,
        private readonly CertificateRenderer $renderer,
    ) {}

    public function show(Request $request, EmployeeAward $employeeAward): Response
    {
        $this->authorizeCertificate($request, $employeeAward);

        $certificate = $this->documents->award($employeeAward, $request->user());
        $own = $request->user()->cannot('awards.view');

        return Inertia::render('awards/certificate', [
            'award' => [
                'id' => $employeeAward->id,
                'certificate_no' => $employeeAward->certificate_no,
                'award_name' => $employeeAward->awardType?->name ?? 'Award',
                'recipient' => $employeeAward->employee?->full_name,
                'awarded_on' => $employeeAward->awarded_on?->toDateString(),
            ],
            'sheet' => $this->renderer->screen($certificate),
            'pdf_url' => route('awards.certificate.pdf', $employeeAward),
            'back' => $own ? '/awards/wall' : '/awards',
        ]);
    }

    public function pdf(Request $request, EmployeeAward $employeeAward): HttpResponse
    {
        $this->authorizeCertificate($request, $employeeAward);

        return $this->renderer->respond($this->documents->award($employeeAward, $request->user()));
    }

    private function authorizeCertificate(Request $request, EmployeeAward $award): void
    {
        abort_unless(AwardCertificates::available($award) && AwardCertificates::viewableBy($award, $request->user()), 404);
    }
}
