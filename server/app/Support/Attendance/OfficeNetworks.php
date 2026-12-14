<?php

namespace App\Support\Attendance;

use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\WorkLocation;
use App\Models\WorkLocationNetwork;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Office networks (ADR 0119): a punch shown to be on site by the internet
 * connection it came through.
 *
 * Every device in an office goes online through the office's router, so the
 * server sees one public address for all of them — the one the provider gave
 * the router. A site keeps the addresses its people punch through
 * ({@see WorkLocationNetwork}), and a punch that arrives from one of them was
 * made on that site's network.
 *
 * **Addresses change.** An office with a fixed address types it once. One whose
 * provider changes it has two ways to keep up without anybody retyping it:
 *
 *  - **a dynamic DNS name** its router keeps pointed at itself, looked up when
 *    a punch is judged ({@see HostResolver});
 *  - **learning it.** The site's own kiosk and QR station screen stand on the
 *    site and talk to the server all day, so the address they come from is
 *    the office's ({@see learnFromDevice()}). A site with neither can learn
 *    from its people: an address two different people punched from, each
 *    inside the fence, the same day ({@see learnFromPunch()}). One person
 *    faking a position at home cannot teach it their home's address alone.
 *    A learned address counts only while it keeps being seen
 *    ({@see LEARNED_TRUST_HOURS}): the provider will hand the old one to
 *    somebody else.
 *
 * **IPv6** gives every device its own address, changing by the hour, inside
 * the network's /64. A learned or looked-up IPv6 address is matched by its
 * /64 ({@see key()}), as a QR station's own network already is (ADR 0103).
 *
 * The address is the one the request came from. Behind a proxy it is the
 * proxy's unless the proxy is trusted (`TRUSTED_PROXIES`, ADR 0040), which the
 * Locations screen shows by naming the address it sees.
 */
final class OfficeNetworks
{
    /** How long a learned address keeps counting after it was last seen: a weekend, and the Monday morning after it. */
    public const LEARNED_TRUST_HOURS = 72;

    /** A learned address nobody has seen for this long is forgotten. */
    public const FORGET_AFTER_DAYS = 30;

    /** How many different people must punch from an address, inside the fence, before it is learned. */
    public const AGREEING_PEOPLE = 2;

    /** …within this many hours of each other. */
    public const AGREEMENT_HOURS = 24;

    /** A position surer than this, in metres, can teach the site an address. */
    public const LEARN_MAX_ACCURACY_METERS = 50;

    /** A device reporting the same address is written down at most this often. */
    public const DEVICE_SEEN_EVERY_MINUTES = 5;

    /**
     * Addresses that are never an office's public one — the local network, the
     * loopback, a provider's shared space. Seen only when SYNAPSE runs inside
     * the office's own network, or behind a proxy it does not trust.
     */
    public const LOCAL_RANGES = [
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '0.0.0.0/8',
        '::1/128',
        'fc00::/7',
        'fe80::/10',
    ];

    /** The widest range a site may be given: anything wider is not one office. */
    public const MIN_PREFIX_V4 = 16;

    public const MIN_PREFIX_V6 = 32;

    /** How a learned address was learned, for the screen and the audit log. */
    public const LEARNED_FROM_WORDS = [
        'kiosk' => 'its kiosk',
        'qr_station' => 'its QR station screen',
        'punches' => 'people punching inside its fence',
    ];

    public function __construct(private readonly HostResolver $resolver) {}

    // ── Judging a punch ──────────────────────────────────────────────────────

    /**
     * Whether an address is one of these sites' office networks — null when
     * none of them has one, so there is nothing to check against. The sites are
     * the person's fence ({@see WorkLocation::fenceFor()}).
     *
     * @param  Collection<int, WorkLocation>  $locations
     */
    public function check(Collection $locations, ?string $ip): ?NetworkVerdict
    {
        if ($locations->isEmpty()) {
            return null;
        }

        $locations->load(['networks' => fn ($query) => $query->trusted()->orderBy('id')]);

        if ($locations->every(fn (WorkLocation $location): bool => $location->networks->isEmpty())) {
            return null;
        }

        $ip = self::plain($ip);

        if ($ip === null) {
            return new NetworkVerdict(false);
        }

        foreach ($locations as $location) {
            foreach ($location->networks as $network) {
                if ($this->matches($network, $ip)) {
                    return new NetworkVerdict(true, $location, $network);
                }
            }
        }

        return new NetworkVerdict(false);
    }

    /**
     * Whether an address falls in this network.
     */
    public function matches(WorkLocationNetwork $network, string $ip): bool
    {
        $ip = self::plain($ip);

        if ($ip === null) {
            return false;
        }

        if ($network->kind !== 'hostname') {
            return IpUtils::checkIp($ip, $network->value);
        }

        foreach ($this->resolver->addresses($network->value) as $address) {
            $key = self::key($address);

            if ($key !== null && IpUtils::checkIp($ip, $key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What a clock screen tells somebody before they punch: whether their
     * policy asks for the office network for this way of punching, and whether
     * they are on it. Null when it does not ask.
     *
     * @return array{on_network: ?bool, site: ?string}|null
     */
    public function status(Employee $employee, ?string $ip, AttendancePolicySettings $policy, string $source): ?array
    {
        if (! $policy->checksNetwork() && ! ($source === 'web' && $policy->webRequiresNetwork)) {
            return null;
        }

        $verdict = $this->check(WorkLocation::fenceFor($employee), $ip);

        return [
            'on_network' => $verdict?->onNetwork,
            'site' => $verdict?->location?->name,
        ];
    }

    /**
     * The addresses a dynamic DNS name points at now — for the Locations screen.
     *
     * @return list<string>
     */
    public function resolve(string $host): array
    {
        return $this->resolver->addresses($host);
    }

    // ── Learning ─────────────────────────────────────────────────────────────

    /**
     * A kiosk or QR station screen at a site reached the server from this
     * address: it is the site's, for as long as it keeps being seen. Only a
     * public address is learned, and only by a site that learns from its
     * devices. Written at most every {@see DEVICE_SEEN_EVERY_MINUTES}.
     *
     * @param  string  $from  `kiosk` or `qr_station`.
     */
    public function learnFromDevice(?WorkLocation $site, ?string $ip, string $from, string $deviceName): void
    {
        if ($site === null || ! $site->learn_network_from_devices || $site->trashed()) {
            return;
        }

        $this->remember($site, $ip, $from, "its {$this->deviceWord($from)} “{$deviceName}”");
    }

    /**
     * A punch was made inside a site's fence, with a sure position, from this
     * address. Once {@see AGREEING_PEOPLE} different people have done that
     * within {@see AGREEMENT_HOURS}, the address is the site's. A punch the
     * phone queued while offline says nothing: it was sent from wherever the
     * phone next found a connection.
     */
    public function learnFromPunch(AttendancePunch $punch): void
    {
        $site = $punch->work_location_id !== null ? WorkLocation::query()->find($punch->work_location_id) : null;

        if ($site === null
            || ! $site->learn_network_from_punches
            || ! in_array($punch->source, AttendancePunch::LOCATED_SOURCES, true)
            || $punch->within_geofence !== true
            || $punch->device_punched_at !== null
            || $punch->accuracy === null
            || (float) $punch->accuracy > self::LEARN_MAX_ACCURACY_METERS
            || $punch->ip_network === null
            || ! self::isPublic($punch->ip_address)) {
            return;
        }

        $agreeing = AttendancePunch::query()
            ->where('work_location_id', $site->id)
            ->where('ip_network', $punch->ip_network)
            ->where('within_geofence', true)
            ->whereNull('device_punched_at')
            ->whereNotNull('accuracy')
            ->where('accuracy', '<=', self::LEARN_MAX_ACCURACY_METERS)
            ->where('received_at', '>=', now()->subHours(self::AGREEMENT_HOURS))
            ->distinct()
            ->count('employee_id');

        if ($agreeing < self::AGREEING_PEOPLE) {
            return;
        }

        $this->remember($site, $punch->ip_address, 'punches', "{$agreeing} people punching inside its fence");
    }

    /**
     * Write a learned address down, or say it was seen again. A new one goes to
     * the audit log: an address that decides who is on site should never
     * appear unnoticed. An address the site was already given by hand is not
     * learned twice.
     */
    private function remember(WorkLocation $site, ?string $ip, string $from, string $how): void
    {
        if (! self::isPublic($ip)) {
            return;
        }

        $key = (string) self::key($ip);

        $existing = WorkLocationNetwork::query()
            ->where('work_location_id', $site->id)
            ->where('kind', 'learned')
            ->where('value', $key)
            ->first();

        if ($existing?->last_seen_at !== null && $existing->last_seen_at->gt(now()->subMinutes(self::DEVICE_SEEN_EVERY_MINUTES))) {
            return;
        }

        if ($existing === null) {
            $given = WorkLocationNetwork::query()
                ->where('work_location_id', $site->id)
                ->where('kind', 'address')
                ->get();

            if ($given->contains(fn (WorkLocationNetwork $network): bool => $this->matches($network, (string) $ip))) {
                return;
            }
        }

        // An upsert, not a create: two punches or a kiosk and a screen may learn
        // the same address at the same moment, and a punch's transaction must
        // never fail on the second.
        WorkLocationNetwork::query()->upsert([[
            'organization_id' => $site->organization_id,
            'work_location_id' => $site->id,
            'kind' => 'learned',
            'value' => $key,
            'learned_from' => $from,
            'last_seen_at' => now(),
        ]], ['work_location_id', 'kind', 'value'], ['learned_from', 'last_seen_at']);

        WorkLocationNetwork::query()
            ->where('work_location_id', $site->id)
            ->where('kind', 'learned')
            ->where('last_seen_at', '<', now()->subDays(self::FORGET_AFTER_DAYS))
            ->delete();

        if ($existing === null) {
            ActivityLogger::log(
                event: 'created',
                description: "Learned an office network for \"{$site->name}\" from {$how}",
                subject: $site,
                properties: ['network' => $key, 'learned_from' => $from],
                logName: 'company-setup',
                subjectLabel: $site->name,
            );
        }
    }

    private function deviceWord(string $from): string
    {
        return $from === 'kiosk' ? 'kiosk' : 'QR station';
    }

    // ── Addresses ────────────────────────────────────────────────────────────

    /**
     * The network an address is matched by: an IPv4 address whole; an IPv6
     * one as its /64, which every device on one network shares. An IPv4
     * address written as IPv6 (`::ffff:203.0.113.4`) is read as IPv4.
     */
    public static function key(?string $ip): ?string
    {
        $packed = self::packed($ip);

        if ($packed === null) {
            return null;
        }

        return strlen($packed) === 4
            ? (string) inet_ntop($packed)
            : inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }

    /**
     * The address in its canonical form, IPv4 unwrapped — or null when it is
     * not one.
     */
    public static function plain(?string $ip): ?string
    {
        $packed = self::packed($ip);

        return $packed === null ? null : (string) inet_ntop($packed);
    }

    /**
     * Whether an address could be an office's public one — not the local
     * network, the loopback or a provider's shared space.
     */
    public static function isPublic(?string $ip): bool
    {
        $ip = self::plain($ip);

        return $ip !== null && ! IpUtils::checkIp($ip, self::LOCAL_RANGES);
    }

    /**
     * An address, or a range such as `203.0.113.0/24` no wider than one
     * office's ({@see MIN_PREFIX_V4}, {@see MIN_PREFIX_V6}).
     */
    public static function isAddressOrRange(string $value): bool
    {
        [$address, $bits] = array_pad(explode('/', trim($value), 2), 2, null);

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if ($bits === null) {
            return true;
        }

        $v6 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

        return ctype_digit($bits)
            && (int) $bits <= ($v6 ? 128 : 32)
            && (int) $bits >= ($v6 ? self::MIN_PREFIX_V6 : self::MIN_PREFIX_V4);
    }

    /**
     * A DNS name such as `office.example.ddns.net`: letters, digits and
     * hyphens in labels, a dot between them, and not an address.
     */
    public static function isHostname(string $value): bool
    {
        return strlen($value) <= 253
            && filter_var($value, FILTER_VALIDATE_IP) === false
            && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/i', $value) === 1;
    }

    /**
     * What somebody typed, read as the network it names: an address or range
     * (written canonically), or a DNS name (lower case, without a scheme, a
     * path or a trailing dot — what a router's settings page shows). Null when
     * it is neither.
     *
     * @return array{kind: 'address'|'hostname', value: string}|null
     */
    public static function parse(string $value): ?array
    {
        $value = strtolower(trim($value));

        if ($value === '') {
            return null;
        }

        [$address, $bits] = array_pad(explode('/', $value, 2), 2, null);

        if (filter_var($address, FILTER_VALIDATE_IP) !== false) {
            if (! self::isAddressOrRange($value)) {
                return null;
            }

            $canonical = (string) inet_ntop((string) inet_pton($address));

            return ['kind' => 'address', 'value' => $bits === null ? $canonical : "{$canonical}/".(int) $bits];
        }

        $host = rtrim((string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $value), '/');
        $host = rtrim(explode('/', $host, 2)[0], '.');

        return self::isHostname($host) ? ['kind' => 'hostname', 'value' => $host] : null;
    }

    private static function packed(?string $ip): ?string
    {
        $ip = trim((string) $ip);
        $packed = $ip === '' ? false : @inet_pton($ip);

        if ($packed === false) {
            return null;
        }

        // IPv4-mapped IPv6: ::ffff:a.b.c.d
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return substr($packed, 12);
        }

        return $packed;
    }
}
