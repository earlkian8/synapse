import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { GuideStepKey } from './setup-steps';
import type { KpiSetupPageProps } from './types';

/**
 * The guided setup on a page that does not carry the setup itself —
 * Performance Management (ADR 0110). The page's `setup` prop is optional: it is
 * fetched only once the guide opens, and again after each change (a save
 * redirects back with a full page that leaves optional props out). The last
 * copy stays on show meanwhile, so the guide never blanks between a save and
 * the fresh data.
 *
 * `setup` is `undefined` when not fetched, `null` when the user may not see it.
 */
export function useSetupGuide(setup: KpiSetupPageProps | null | undefined) {
    const [open, setOpen] = useState(false);
    const [step, setStep] = useState<GuideStepKey | undefined>(undefined);
    const [cached, setCached] = useState<KpiSetupPageProps | null>(
        setup ?? null,
    );

    // Keep the newest copy the server sent.
    if (setup && setup !== cached) {
        setCached(setup);
    }

    // Fetch it whenever the guide is open without it — external sync, no state.
    useEffect(() => {
        if (open && setup === undefined) {
            router.reload({ only: ['setup'] });
        }
    }, [open, setup]);

    return {
        open,
        step,
        setup: cached,
        refreshing: open && setup === undefined && cached !== null,
        openAt: (at?: GuideStepKey) => {
            setStep(at);
            setOpen(true);
        },
        onOpenChange: setOpen,
    };
}
