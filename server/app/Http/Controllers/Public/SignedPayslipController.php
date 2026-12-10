<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Models\User;
use App\Support\Payroll\PayrollDocuments;
use App\Support\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * A payslip opened from the app's short-lived link (ADR 0118), as a PDF. Like a
 * certificate ({@see SignedCertificateController}) there is no session or token
 * here: the signature in the address is the key — minted for this payslip and
 * this person minutes ago — so the route's `signed` middleware checks it, and
 * the payslip's own company is bound to draw it. Still theirs and still
 * released, or a 404.
 */
class SignedPayslipController extends Controller
{
    public function __invoke(int $payslip, int $user, Tenancy $tenancy, PayrollDocuments $documents): Response
    {
        $found = Payslip::query()->with(['organization', 'run'])->find($payslip);
        $holder = User::query()->find($user);

        abort_if($found === null || $found->organization === null || $holder === null, 404);

        return $tenancy->runFor($found->organization, function () use ($found, $holder, $documents): Response {
            $theirs = $found->person()->value('user_id') === $holder->id;

            abort_unless($theirs && $found->run?->status === 'released', 404);

            return response($documents->payslip($found), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.PayrollDocuments::payslipFilename($found).'"',
                'Cache-Control' => 'no-store, private',
            ]);
        });
    }
}
