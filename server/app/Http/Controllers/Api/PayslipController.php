<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Queries\PayrollScreens;
use App\Support\Hashid;
use App\Support\Payroll\PayslipPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * My payslips in the app (ADR 0118), `payroll.view-own`: the same list and the
 * same payslip as on the web ({@see PayrollScreens}, {@see PayslipPresenter}),
 * and a short-lived link to its PDF. A payslip that isn't the signer's, or not
 * released yet, is a 404.
 */
class PayslipController extends Controller
{
    private const LINK_MINUTES = 10;

    public function index(Request $request, PayrollScreens $screens): JsonResponse
    {
        return response()->json(['data' => $screens->mine($request->user())]);
    }

    public function show(Request $request, string $payslip): JsonResponse
    {
        $found = $this->own($request, $payslip);

        if ($found->viewed_at === null) {
            $found->forceFill(['viewed_at' => now()])->saveQuietly();
        }

        return response()->json(['data' => PayslipPresenter::present($found)]);
    }

    /**
     * The phone's browser has no token: it opens the PDF from a link signed for
     * this payslip and this person, good for a few minutes.
     */
    public function pdfLink(Request $request, string $payslip): JsonResponse
    {
        $found = $this->own($request, $payslip);
        $expires = now()->addMinutes(self::LINK_MINUTES);

        return response()->json(['data' => [
            'url' => URL::temporarySignedRoute('api.documents.payslip', $expires, ['payslip' => $found->id, 'user' => $request->user()->id]),
            'expires_at' => $expires->toIso8601String(),
        ]]);
    }

    private function own(Request $request, string $hashid): Payslip
    {
        $employeeId = $request->user()->employee()->value('id');
        $id = Hashid::decode($hashid);

        abort_if($employeeId === null || $id === null, 404);

        $payslip = Payslip::query()->with('run')->where('employee_id', $employeeId)->released()->find($id);

        abort_if($payslip === null, 404);

        return $payslip;
    }
}
