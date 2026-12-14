<?php

namespace App\Queries\Setup;

use App\Http\Resources\WorkLocationResource;
use App\Models\AttendancePolicy;
use App\Models\Department;
use App\Models\Employee;
use App\Models\WorkLocation;
use App\Models\WorkSchedule;
use App\Support\Attendance\OfficeNetworks;
use App\Support\OrganizationClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Company Setup → Locations (ADR 0040): the company's sites, each a fence drawn
 * on a map, who is based where, and the schedule and attendance policy people
 * based at a site default to.
 */
class LocationsScreen implements SetupScreen
{
    public function toArray(Request $request): array
    {
        return [
            'locations' => WorkLocationResource::collection($this->listing()->with([
                'employees:id',
                'networks' => fn ($query) => $query->orderByRaw("case kind when 'address' then 0 when 'hostname' then 1 else 2 end")->orderBy('id'),
            ])->get())->resolve($request),
            'archivedLocations' => WorkLocationResource::collection($this->listing()->onlyTrashed()->get())->resolve($request),
            'options' => [
                'schedules' => WorkSchedule::query()->orderBy('name')->get(['id', 'name']),
                'policies' => AttendancePolicy::query()->orderBy('name')->get(['id', 'name']),
                'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
                // A site can keep its own clock (ADR 0079); null keeps the company's.
                'timezones' => OrganizationClock::options(),
                'organizationTimezone' => OrganizationClock::timezone(),
                'employees' => Employee::query()
                    ->orderBy('first_name')
                    ->orderBy('last_name')
                    ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'employee_no', 'department_id', 'photo'])
                    ->map(fn (Employee $employee): array => [
                        'id' => $employee->id,
                        'full_name' => $employee->full_name,
                        'initials' => $employee->initials(),
                        'employee_no' => $employee->employee_no,
                        'department_id' => $employee->department_id,
                        'photo' => $employee->photo_url,
                    ]),
            ],
            // Policies that check where people punch — which is only as good as
            // the sites drawn here.
            'checkingPolicies' => AttendancePolicy::query()
                ->get(['id', 'name', 'settings'])
                ->filter(fn (AttendancePolicy $policy): bool => $policy->settings()->geofence !== 'off')
                ->map(fn (AttendancePolicy $policy): array => ['name' => $policy->name, 'mode' => $policy->settings()->geofence])
                ->values(),
            // Policies that want the office network (ADR 0119) — which is only
            // as good as the networks given to the sites here.
            'networkPolicies' => AttendancePolicy::query()
                ->get(['id', 'name', 'settings'])
                ->filter(fn (AttendancePolicy $policy): bool => $policy->settings()->checksNetwork() || $policy->settings()->webRequiresNetwork)
                ->map(fn (AttendancePolicy $policy): array => ['name' => $policy->name, 'mode' => $policy->settings()->checksNetwork() ? $policy->settings()->geofence : 'web'])
                ->values(),
            // The connection this page was opened on: what "Add this
            // connection" adds, and whether it is already a site's.
            'connection' => $this->connection($request),
            'can' => ['manage' => $request->user()->can('setup.locations.manage')],
        ];
    }

    /**
     * The address SYNAPSE sees this browser on (ADR 0119), the network adding
     * it would add (an IPv6 address's /64), whether it could be an office's
     * public address at all — a local one means SYNAPSE runs inside the
     * network, or behind a proxy it does not trust — and the site it already
     * belongs to.
     *
     * @return array{ip: ?string, network: ?string, is_public: bool, site: ?string}
     */
    private function connection(Request $request): array
    {
        $ip = OfficeNetworks::plain($request->ip());

        return [
            'ip' => $ip,
            'network' => OfficeNetworks::key($ip),
            'is_public' => OfficeNetworks::isPublic($ip),
            'site' => app(OfficeNetworks::class)->check(WorkLocation::query()->active()->get(), $ip)?->location?->name,
        ];
    }

    /**
     * @return Builder<WorkLocation>
     */
    private function listing(): Builder
    {
        return WorkLocation::query()
            ->with(['defaultSchedule:id,name', 'policy:id,name'])
            ->withCount('employees')
            ->orderByDesc('is_active')
            ->orderBy('name');
    }
}
