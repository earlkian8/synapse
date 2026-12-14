<?php

namespace App\Support\Attendance;

use Illuminate\Support\Facades\Cache;

/**
 * Looks up the addresses a dynamic DNS name points at (ADR 0119): the name an
 * office's router keeps pointed at itself while its provider changes its
 * address.
 *
 * An answer is kept for {@see CACHE_SECONDS}, so judging a punch costs a lookup
 * at most once every few minutes per name, and a router that has just moved is
 * followed within them. A name that does not answer is asked again sooner.
 *
 * Bound in the container, so a test can answer for the network.
 */
class HostResolver
{
    public const CACHE_SECONDS = 300;

    public const FAILURE_CACHE_SECONDS = 60;

    /**
     * The IPv4 and IPv6 addresses the name points at now, or none.
     *
     * @return list<string>
     */
    public function addresses(string $host): array
    {
        $key = 'office-network-host:'.strtolower($host);
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $addresses = $this->lookUp($host);

        Cache::put($key, $addresses, $addresses === [] ? self::FAILURE_CACHE_SECONDS : self::CACHE_SECONDS);

        return $addresses;
    }

    /**
     * Ask DNS. The trailing dot makes the name absolute, so the server's own
     * search domains are never tried.
     *
     * @return list<string>
     */
    protected function lookUp(string $host): array
    {
        $absolute = rtrim($host, '.').'.';
        $v4 = @gethostbynamel($absolute) ?: [];
        $v6 = array_map(
            fn (array $record): string => (string) ($record['ipv6'] ?? ''),
            @dns_get_record($absolute, DNS_AAAA) ?: [],
        );

        return array_values(array_unique(array_filter(
            [...$v4, ...$v6],
            fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false,
        )));
    }
}
