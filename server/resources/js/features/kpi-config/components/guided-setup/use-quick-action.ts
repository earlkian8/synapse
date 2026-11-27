import type { RequestPayload } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * One-click writes from the guided setup — add a ready-made scale, open a
 * cycle — with the button that started each one spinning on its own. The page
 * keeps its state (Inertia v3 preserves it on a POST), so the guide stays open
 * on the step it was on.
 */
export function useQuickAction() {
    const [busy, setBusy] = useState<string | null>(null);

    const run = (
        key: string,
        url: string,
        data: RequestPayload,
        onSuccess?: () => void,
    ) =>
        router.post(url, data, {
            preserveScroll: true,
            onStart: () => setBusy(key),
            onFinish: () => setBusy(null),
            onSuccess: () => onSuccess?.(),
        });

    return { busy, run };
}
