<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAward;
use App\Models\EmployeeCertification;
use App\Models\User;
use App\Support\Awards\AwardCertificates;
use App\Support\Certificates\CertificateDocuments;
use App\Support\Certificates\CertificateRenderer;
use App\Support\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * A training or award certificate opened from the app's short-lived link (ADR
 * 0111), as a PDF in the company's design. Like a Certificate of Employment
 * ({@see CertificateDownloadController}) there is no session or token here:
 * the signature in the address is the key — minted for this certificate and
 * this person minutes ago — so the route's `signed` middleware checks it, and
 * the certificate's own company is bound to draw it.
 */
class SignedCertificateController extends Controller
{
    public const KINDS = ['training', 'award'];

    public function __invoke(string $kind, int $subject, int $user, Tenancy $tenancy, CertificateDocuments $documents, CertificateRenderer $renderer): Response
    {
        $record = match ($kind) {
            'training' => EmployeeCertification::query()->with('organization')->find($subject),
            'award' => EmployeeAward::query()->with('organization')->find($subject),
            default => null,
        };
        $holder = User::query()->find($user);

        abort_if($record === null || $record->organization === null || $holder === null, 404);

        return $tenancy->runFor($record->organization, function () use ($record, $holder, $documents, $renderer): Response {
            // Still theirs: the link was minted for the certificate's own holder.
            $theirs = $record->employee()->withTrashed()->value('user_id') === $holder->id;

            if ($record instanceof EmployeeCertification) {
                abort_unless($theirs && $record->fromTraining(), 404);

                return $renderer->respond($documents->training($record));
            }

            abort_unless($theirs && AwardCertificates::available($record), 404);

            return $renderer->respond($documents->award($record, $holder, ' from the mobile app'));
        });
    }
}
