<?php

use App\Support\Attendance\AttendancePolicySettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The office network moves from the policy to the site (ADR 0119).
     *
     * A policy used to keep its own list of addresses a web punch had to come
     * from (`capture.web_ip_allowlist`, ADR 0040). The addresses are now a
     * site's, and the policy only says whether a web punch needs one
     * (`capture.web_requires_network`). So nothing gets looser:
     *
     *  - every address a policy listed is given to each of the company's sites
     *    (archived ones aside), labelled with the policy it came from — the old
     *    list held for everybody under the policy, wherever they were based;
     *  - the policy keeps refusing web punches from anywhere else.
     *
     * A company with a list but no site keeps the rule and has no network to
     * meet it with, so its web punches are refused until a site has one. That
     * is stricter than before, and said on the Locations and policy screens;
     * loosening a security rule nobody asked to loosen would be worse.
     *
     * A day already snapshotted with the old list reads as needing the office
     * network ({@see AttendancePolicySettings::fromArray()}).
     */
    public function up(): void
    {
        $now = now();

        DB::table('attendance_policies')->orderBy('id')->each(function (object $policy) use ($now): void {
            $settings = json_decode((string) $policy->settings, true);

            if (! is_array($settings) || ! array_key_exists('web_ip_allowlist', (array) ($settings['capture'] ?? []))) {
                return;
            }

            $addresses = array_values(array_unique(array_filter(
                array_map(fn ($ip): string => trim((string) $ip), (array) $settings['capture']['web_ip_allowlist']),
                fn (string $ip): bool => $ip !== '',
            )));

            unset($settings['capture']['web_ip_allowlist']);
            $settings['capture']['web_requires_network'] = $addresses !== [];

            DB::table('attendance_policies')->where('id', $policy->id)->update(['settings' => json_encode($settings)]);

            if ($addresses === []) {
                return;
            }

            $sites = DB::table('work_locations')
                ->where('organization_id', $policy->organization_id)
                ->whereNull('deleted_at')
                ->pluck('id');

            foreach ($sites as $site) {
                DB::table('work_location_networks')->insertOrIgnore(array_map(fn (string $address): array => [
                    'organization_id' => $policy->organization_id,
                    'work_location_id' => $site,
                    'kind' => 'address',
                    'value' => $address,
                    'label' => mb_substr('From the “'.$policy->name.'” policy', 0, 120),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $addresses));
            }
        });
    }

    /**
     * The addresses stay with the sites; the policies are not given lists back.
     */
    public function down(): void {}
};
