<?php

namespace App\Http\Controllers\Training;

use App\Http\Controllers\Controller;
use App\Http\Resources\TrainingCertificateResource;
use App\Models\EmployeeCertification;
use App\Models\TrainingProgram;
use App\Support\Certificates\CertificateDocuments;
use App\Support\Certificates\CertificateRenderer;
use App\Support\Training\TrainingCertificates;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The certificates training has issued (ADR 0075): the register with each
 * one's standing — valid, expiring, expired or renewed — its CSV export, and a
 * certificate to print, in the company's design (ADR 0111). The register needs
 * `training.view`; a certificate can be seen and downloaded by whoever may see
 * the register, and by its own holder.
 */
class TrainingCertificateController extends Controller
{
    use TrainingResponses;

    public function index(Request $request): Response
    {
        $certificates = TrainingCertificates::register()->latest('issued_date')->latest('id')->get();
        $listed = TrainingCertificateResource::listing($certificates, $request);

        $counts = collect($listed)->countBy('standing');

        return Inertia::render('training/certificates', [
            'certificates' => $listed,
            'stats' => [
                'valid' => (int) $counts->get('valid', 0),
                'expiring' => (int) $counts->get('expiring', 0),
                'expired' => (int) $counts->get('expired', 0),
                'renewed' => (int) $counts->get('renewed', 0),
            ],
            'expiring_days' => TrainingCertificates::EXPIRING_DAYS,
            // Programs still taking people, to renew a certificate in.
            'programs' => TrainingProgram::query()->recentFirst()->get(['id', 'name', 'start_date', 'end_date', 'issues_certificate'])
                ->filter(fn (TrainingProgram $p): bool => $p->status() !== 'completed')
                ->map(fn (TrainingProgram $p): array => ['hashid' => $p->hashid, 'name' => $p->name, 'status' => $p->status(), 'issues_certificate' => $p->issues_certificate])
                ->values()->all(),
            'standing' => in_array($request->query('standing'), TrainingCertificates::STANDINGS, true) ? $request->query('standing') : null,
            'can' => ['manage' => $request->user()->can('training.manage')],
            'nav' => $this->navCounts($request),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filename = 'training-certificates-'.now()->format('Y-m-d').'.csv';
        $certificates = TrainingCertificates::register()->latest('issued_date')->latest('id')->get();
        $rows = TrainingCertificateResource::listing($certificates, $request);

        return response()->stream(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Certificate No.', 'Employee', 'Employee No.', 'Department', 'Certificate', 'Issuer', 'Issued', 'Expires', 'Standing', 'Score']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['certificate_no'],
                    $row['employee']['full_name'] ?? null,
                    $row['employee']['employee_no'] ?? null,
                    $row['employee']['department'] ?? null,
                    $row['name'],
                    $row['issuer'],
                    $row['issued_date'],
                    $row['expiry_date'] ?? 'No expiry',
                    $row['standing'],
                    $row['score'] === null ? '' : number_format((float) $row['score'], 2),
                ]);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * One certificate, drawn in the design its program prints with (ADR 0111)
     * — for HR, and for its holder.
     */
    public function show(Request $request, EmployeeCertification $certificate, CertificateDocuments $documents, CertificateRenderer $renderer): Response
    {
        $own = $this->authorizeCertificate($request, $certificate);
        $user = $request->user();

        $certificate = TrainingCertificates::register()->whereKey($certificate->id)->firstOrFail();
        $theirs = TrainingCertificates::register()->where('employee_id', $certificate->employee_id)->get();

        return Inertia::render('training/certificate', [
            'certificate' => TrainingCertificateResource::listing(collect([$certificate]), $request, $theirs)[0],
            'sheet' => $renderer->screen($documents->training($certificate)),
            'pdf_url' => route('training.certificates.pdf', $certificate),
            'back' => $own && $user->cannot('training.view') ? '/training/me?tab=certificates' : '/training/certificates',
        ]);
    }

    /**
     * The certificate as a PDF, to download and print.
     */
    public function pdf(Request $request, EmployeeCertification $certificate, CertificateDocuments $documents, CertificateRenderer $renderer): HttpResponse
    {
        $this->authorizeCertificate($request, $certificate);

        return $renderer->respond($documents->training($certificate));
    }

    /**
     * A certificate training issued may be seen by whoever may see the
     * register, and by its own holder — anyone else is told it isn't there.
     *
     * @return bool Whether it is the viewer's own.
     */
    private function authorizeCertificate(Request $request, EmployeeCertification $certificate): bool
    {
        abort_unless($certificate->fromTraining(), 404);

        $user = $request->user();
        $own = $user->can('training.participate') && $certificate->employee_id === $user->employee()->value('id');

        abort_unless($own || $user->can('training.view'), 404);

        return $own;
    }
}
