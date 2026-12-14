/**
 * Endpoint map for Check-ins (ADR 0102), mirroring routes/check-ins.php.
 */
export const checkInRoutes = {
    index: '/check-ins',
    me: '/check-ins/me',
    store: '/check-ins/me',
    /** Team results over a window (a week, a month…), optionally a past one. */
    results: (window?: string, period?: string) => {
        const query = new URLSearchParams({
            ...(window ? { window } : {}),
            ...(period ? { period } : {}),
        }).toString();

        return query ? `/check-ins/results?${query}` : '/check-ins/results';
    },
    settings: '/check-ins/settings',
} as const;
