import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

type HeldVisit = {
    url: string;
    replace: boolean;
    preserveScroll: boolean;
    preserveState: boolean;
};

/**
 * Hold a visit to another page while a form has changes, so the page can ask
 * in its own dialog first, never the browser's. Only a move to another page
 * is held: saving, prefetching on hover and a background reload of part of
 * the page are not leaving.
 *
 * Render a confirmation with `open`, and answer it with `stay()` or
 * `leave()`, which makes the held visit as it was asked for. Closing the tab
 * is not asked about; pair this with {@link useDraftRecovery} so nothing is
 * lost that way either.
 */
export function useLeaveGuard(dirty: boolean) {
    const [held, setHeld] = useState<HeldVisit | null>(null);
    const leaving = useRef(false);

    useEffect(() => {
        if (!dirty) {
            return;
        }

        return router.on('before', (event) => {
            const visit = event.detail.visit;

            if (
                leaving.current ||
                visit.method !== 'get' ||
                visit.prefetch ||
                visit.async ||
                visit.url.pathname === window.location.pathname
            ) {
                return;
            }

            event.preventDefault();
            setHeld({
                url: visit.url.href,
                replace: visit.replace,
                preserveScroll: visit.preserveScroll === true,
                preserveState: visit.preserveState === true,
            });
        });
    }, [dirty]);

    const stay = useCallback(() => setHeld(null), []);

    const leave = useCallback(
        (beforeLeaving?: () => void) => {
            if (!held) {
                return;
            }

            leaving.current = true;
            beforeLeaving?.();
            setHeld(null);

            const { url, ...options } = held;
            router.visit(url, {
                ...options,
                // Should the page stay after all (the visit fails), guard it again.
                onFinish: () => {
                    leaving.current = false;
                },
            });
        },
        [held],
    );

    return { open: held !== null, stay, leave };
}
