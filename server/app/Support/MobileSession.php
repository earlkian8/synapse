<?php

namespace App\Support;

use App\Models\DisciplinaryCase;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\Attendance\ShiftResolver;
use App\Support\CheckIns\CheckInPeriod;
use App\Support\CheckIns\CheckInRhythm;
use App\Support\CheckIns\CheckInWorkflow;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Builds every session the mobile app is ever handed: the token, and the payload
 * describing who the holder is and where they are standing.
 *
 * There are four ways a session comes into being — signing in, registering,
 * switching company, and joining one — and before ADR 0026 the first was the only
 * one, so its shape was inlined in the controller. Now that they must all agree
 * (down to which organisation the token is bound to), they are all minted here.
 *
 * **"Nowhere" is a legitimate place to stand.** An identity that has registered but
 * not yet joined a company gets a real token with `organization_id` left null and
 * an `organization: null` payload. The app routes that state to the join screen
 * rather than treating it as a failed login, which is the whole point of letting
 * people register before anybody has heard of them.
 */
class MobileSession
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * A fresh token bound to `$organization` (or to nothing), plus the payload
     * describing the session it opens.
     *
     * @return array{token: string, user: array<string, mixed>}
     */
    public function open(User $user, ?Organization $organization, ?string $deviceName = null): array
    {
        return [
            'token' => $this->issueToken($user, $organization, $deviceName),
            'user' => $this->payload($user, $organization),
        ];
    }

    /**
     * Re-issue the session on the current token, revoking the one that carried the
     * request. Used when the holder moves — switching company, or joining their
     * first one — so the token's bound organisation never lags the payload's.
     *
     * @return array{token: string, user: array<string, mixed>}
     */
    public function reissue(User $user, ?Organization $organization, ?string $deviceName = 'mobile'): array
    {
        $current = $user->currentAccessToken();

        if ($current instanceof PersonalAccessToken) {
            $current->delete();
        }

        return $this->open($user, $organization, $deviceName);
    }

    /**
     * Describe an identity as seen from a given organisation.
     *
     * Computed with that organisation bound as the tenant, so the employee record,
     * roles and permissions all resolve to it rather than to whichever company the
     * request happened to arrive under.
     *
     * @return array<string, mixed>
     */
    public function payload(User $user, ?Organization $organization): array
    {
        if ($organization === null) {
            return $this->describe($user, null);
        }

        return $this->tenancy->runFor($organization, fn (): array => $this->describe($user, $organization));
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(User $user, ?Organization $organization): array
    {
        // Drop any roles/permissions memoised under a previous tenant.
        $user->forgetCachedPermissions();

        $employee = $organization === null
            ? null
            : $user->employee()->first();

        $checkInsOn = (bool) $organization?->check_ins_enabled;

        $memberships = $user->memberships()
            ->orderByDesc('organization_user.is_default')
            ->orderBy('organizations.name')
            ->get();

        return [
            'id' => $user->id,
            'name' => trim("{$user->first_name} {$user->last_name}"),
            'email' => $user->email,
            'organization' => $organization === null ? null : $this->organizationPayload($organization),
            'organizations' => $memberships
                ->map(fn (Organization $membership): array => $this->organizationPayload($membership))
                ->all(),
            // The single flag the client routes on: no company means the join
            // screen, not an error.
            'needs_workspace' => $memberships->isEmpty(),
            'pending_requests' => WorkspaceJoin::pendingFor($user)
                ->map(fn ($request): array => [
                    'id' => $request->id,
                    'organization' => $request->organization?->name,
                    'requested_human' => $request->created_at?->diffForHumans(),
                ])
                ->all(),
            'employee' => $employee ? [
                'id' => $employee->id,
                'full_name' => $employee->full_name,
                'employee_no' => $employee->employee_no,
                'photo' => $employee->photo_url,
                // The shift the app shows on its clock card: today's, as the
                // resolver says it (ADR 0037) — a roster override included.
                'schedule' => $this->shiftPayload($employee),
                // The clock their days are judged on: their base site's when it
                // keeps its own zone (ADR 0079), the company's otherwise.
                'timezone' => OrganizationClock::zone(WorkLocation::timezoneFor($employee)),
            ] : null,
            'can_clock' => $organization !== null && $user->can('attendance.clock'),
            // My events and recognition (ADR 0070, 0071).
            'can_respond_events' => $organization !== null && $user->can('events.respond'),
            'can_recognize' => $organization !== null && $user->can('awards.participate'),
            // Mood check-ins (ADR 0102): answering one's own, and whether this period's
            // waits — at the company's rhythm, and on a working day under a daily one
            // (ADR 0120).
            'can_check_in' => $checkInsOn && $user->can('check-ins.respond'),
            'check_in_due' => $checkInDue = $checkInsOn && $user->can('check-ins.respond') && app(CheckInWorkflow::class)->due($employee),
            // While it waits: how Home asks it, and whether one tap on a face is the
            // whole check-in (the mood alone) or starts the six questions.
            'check_in' => $checkInDue ? $this->checkInPrompt($employee) : null,
            // Leaving (ADR 0076): their resignation, exit interview and certificate.
            'can_resign' => $organization !== null && $user->can('offboarding.resign'),
            // Training (ADR 0094): their programs, sessions and certificates, and joining.
            'can_train' => $organization !== null && $user->can('training.participate'),
            // Notices served on them (ADR 0105).
            'can_see_notices' => $organization !== null && $user->can('discipline.respond'),
            // Their own released payslips (ADR 0118).
            'can_see_payslips' => $organization !== null && $user->can('payroll.view-own'),
            'notices_to_answer' => $organization !== null && $employee !== null && $user->can('discipline.respond')
                ? DisciplinaryCase::query()->where('employee_id', $employee->id)->served()->open()->whereNull('explained_at')->count()
                : 0,
            // The app's own tour (ADR 0080): owed until answered once.
            'tour' => ['owed' => ProductTour::owesMobile($user), 'version' => ProductTour::MOBILE_VERSION],
        ];
    }

    /**
     * The employee's shift for the organisation's today, as the mobile app reads
     * it: the schedule's name, the day's edges, and what it asks for.
     *
     * @return array<string, mixed>
     */
    /**
     * How the app's Home asks for the check-in that waits (ADR 0120): the question
     * on the card, and whether it is quick — the mood alone, saved with one tap —
     * or the six questions.
     *
     * @return array{quick: bool, prompt: string, rhythm: string, period_label: string}
     */
    private function checkInPrompt(Employee $employee): array
    {
        $rhythm = CheckInPeriod::rhythm();

        return [
            'quick' => ! app(CheckInWorkflow::class)->asksEverything($employee),
            'prompt' => match ($rhythm) {
                CheckInRhythm::DAILY => 'How’s work today?',
                CheckInRhythm::WEEKLY => 'How’s your week going?',
                CheckInRhythm::FORTNIGHTLY => 'How are these two weeks going?',
                CheckInRhythm::QUARTERLY => 'How’s this quarter going?',
                default => 'How’s '.CheckInPeriod::current()->format('F').' going?',
            },
            'rhythm' => $rhythm,
            'period_label' => CheckInPeriod::label(),
        ];
    }

    private function shiftPayload(Employee $employee): array
    {
        $shift = app(ShiftResolver::class)->for($employee, OrganizationClock::today(WorkLocation::timezoneFor($employee)));

        return [
            'name' => $shift->scheduleName ?? 'Default hours',
            'start_time' => $shift->startTime(),
            'end_time' => $shift->endTime(),
            'hours' => $shift->label(),
            'grace_minutes' => $shift->graceMinutes,
            'required_hours' => round($shift->requiredMinutes / 60, 2),
            'is_working_day' => $shift->isWorkingDay,
        ];
    }

    /**
     * Mint a personal access token, bound to one organisation or to none.
     */
    private function issueToken(User $user, ?Organization $organization, ?string $deviceName): string
    {
        $token = $user->createToken($deviceName ?: 'mobile');

        $token->accessToken->forceFill(['organization_id' => $organization?->id])->save();

        return $token->plainTextToken;
    }

    /**
     * @return array<string, mixed>
     */
    private function organizationPayload(Organization $organization): array
    {
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'logo' => $organization->logo_url,
            'initials' => $organization->initials(),
            // The clock the app shows punch times on, whatever zone the phone is in.
            'timezone' => $organization->timezone,
        ];
    }
}
