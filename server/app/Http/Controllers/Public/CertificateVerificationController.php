<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\Certificates\CertificateVerifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Checking a certificate (ADR 0111). Public on purpose: whoever is handed a
 * certificate — an employer, a client, an auditor — has no account here. The
 * QR code opens a certificate's own address; the address printed beside it
 * opens a box to type the code into. Throttled, because a code is only safe
 * while guessing one is slow.
 */
class CertificateVerificationController extends Controller
{
    public function __construct(private readonly CertificateVerifications $verifications) {}

    /**
     * The box to type a code into.
     */
    public function index(): Response
    {
        return Inertia::render('verify-certificate', ['code' => null, 'result' => null]);
    }

    /**
     * A typed code, sent to its own address.
     */
    public function lookup(Request $request): RedirectResponse
    {
        $code = CertificateVerifications::normalize((string) $request->input('code'));

        return $code === ''
            ? redirect()->route('certificates.verify.index')
            : redirect()->route('certificates.verify', ['code' => CertificateVerifications::display($code)]);
    }

    /**
     * What a code stands for, or that no certificate has it.
     */
    public function show(string $code): Response
    {
        return Inertia::render('verify-certificate', [
            'code' => $code,
            'result' => $this->verifications->check($code),
        ]);
    }
}
