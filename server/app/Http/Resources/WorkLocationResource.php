<?php

namespace App\Http\Resources;

use App\Models\Employee;
use App\Models\WorkLocation;
use App\Models\WorkLocationNetwork;
use App\Support\Attendance\OfficeNetworks;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WorkLocation
 */
class WorkLocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'hashid' => $this->hashid,
            'name' => $this->name,
            'address' => $this->address,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'radius_meters' => (int) $this->radius_meters,
            // A circle, or a shape drawn corner by corner (ADR 0079).
            'fence_type' => $this->fence_type ?? 'circle',
            'polygon' => $this->shape(),
            'fence_label' => $this->fenceLabel(),
            // Null: the organisation's clock.
            'timezone' => $this->timezone,
            'default_work_schedule_id' => $this->default_work_schedule_id,
            'attendance_policy_id' => $this->attendance_policy_id,
            'schedule_name' => $this->whenLoaded('defaultSchedule', fn () => $this->defaultSchedule?->name),
            'policy_name' => $this->whenLoaded('policy', fn () => $this->policy?->name),
            // How the site learns its office network's address (ADR 0119).
            'learn_network_from_devices' => (bool) ($this->learn_network_from_devices ?? true),
            'learn_network_from_punches' => (bool) ($this->learn_network_from_punches ?? false),
            // Its office network: what it was given, and what it learned —
            // a learned address it has not seen lately included, marked.
            'networks' => $this->whenLoaded('networks', fn () => $this->networks
                ->map(fn (WorkLocationNetwork $network): array => [
                    'id' => $network->id,
                    'kind' => $network->kind,
                    'value' => $network->value,
                    'label' => $network->label,
                    'learned_from' => $network->learned_from,
                    'last_seen_at' => $network->last_seen_at?->toIso8601String(),
                    'trusted' => $network->isTrusted(),
                    // Where a dynamic DNS name points now.
                    'resolves_to' => $network->kind === 'hostname' ? app(OfficeNetworks::class)->resolve($network->value) : null,
                ])
                ->values()
                ->all()),
            'is_active' => (bool) $this->is_active,
            'is_archived' => $this->trashed(),
            'employees_count' => (int) ($this->employees_count ?? 0),
            // Who is based here, and for whom it is the primary site.
            'people' => $this->whenLoaded('employees', fn () => $this->employees
                ->map(fn (Employee $employee): array => [
                    'id' => $employee->id,
                    'is_primary' => (bool) $employee->pivot->is_primary,
                ])
                ->values()
                ->all()),
        ];
    }
}
