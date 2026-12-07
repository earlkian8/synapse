<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeAwardResource;
use App\Models\Employee;
use App\Models\EmployeeAward;
use App\Support\Awards\AwardCertificates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\URL;

/**
 * The signed-in employee's own recognitions for the mobile app, and a link to
 * each one's certificate (ADR 0111). Self-scoped and read-only — awards are
 * granted from the web Awards module.
 */
class AwardController extends Controller
{
    /** How long a certificate link works. */
    private const LINK_MINUTES = 10;

    public function index(Request $request): AnonymousResourceCollection
    {
        $employee = $this->employee($request);

        $awards = EmployeeAward::query()
            ->where('employee_id', $employee->id)
            ->with(['awardType', 'grantedBy:id,first_name,last_name'])
            ->latestFirst()
            ->get();

        return EmployeeAwardResource::collection($awards);
    }

    /**
     * A link to one of the person's award certificates as a PDF in the
     * company's design (ADR 0111), which works for a few minutes without a
     * token — the phone hands it to its browser, which shows, shares and saves
     * it.
     */
    public function certificateLink(Request $request, EmployeeAward $employeeAward): JsonResponse
    {
        abort_unless($employeeAward->employee_id === $this->employee($request)->id && AwardCertificates::available($employeeAward), 404);

        $expires = now()->addMinutes(self::LINK_MINUTES);

        return response()->json(['data' => [
            'url' => URL::temporarySignedRoute('api.documents.certificate-pdf', $expires, ['kind' => 'award', 'subject' => $employeeAward->id, 'user' => $request->user()->id]),
            'expires_at' => $expires->toIso8601String(),
        ]]);
    }

    /**
     * Resolve the token user's Employee, or 403 if the account is unlinked.
     */
    private function employee(Request $request): Employee
    {
        $employee = $request->user()->employee()->first();

        abort_unless($employee !== null, 403, 'Your account is not linked to an employee record.');

        return $employee;
    }
}
