import { useCallback, useEffect, useState } from 'react';

type Stored<T> = {
    value: T;
    /** What the form started from (a record's last save), so a draft of an older version is not offered. */
    base: string | null;
    at: number;
};

/** How long after the last change a draft is written. */
const WRITE_DELAY_MS = 600;

/** How long a draft is kept for. */
const KEEP_MS = 14 * 24 * 60 * 60 * 1000;

function read<T>(key: string, base: string | null): Stored<T> | null {
    try {
        const raw = window.localStorage.getItem(key);

        if (!raw) {
            return null;
        }

        const stored = JSON.parse(raw) as Stored<T>;

        if (stored.base !== base || Date.now() - stored.at > KEEP_MS) {
            window.localStorage.removeItem(key);

            return null;
        }

        return stored;
    } catch {
        return null;
    }
}

function forget(key: string) {
    try {
        window.localStorage.removeItem(key);
    } catch {
        // Storage may be off; there is nothing to forget then.
    }
}

/**
 * Keep a form's unsaved changes on this device while they are being made,
 * and offer them back when the page is opened again — after the tab was
 * closed, the browser restarted or the page reloaded. The way to leave a form
 * without asking through the browser's own dialog, and without losing work.
 *
 * `found` is a draft waiting to be restored or discarded; while it waits,
 * nothing is written over it — until the form is changed instead, which means
 * the person moved on, and the new changes are kept in its place. Call
 * `clear()` once the form is saved, or when the person chose to leave its
 * changes behind.
 */
export function useDraftRecovery<T>(
    id: string,
    value: T,
    dirty: boolean,
    base: string | null,
) {
    const key = `synapse:draft:${id}`;
    const [found, setFound] = useState<Stored<T> | null>(() =>
        typeof window === 'undefined' ? null : read<T>(key, base),
    );

    // Changed without restoring it: the waiting draft gives way to the new one.
    if (found !== null && dirty) {
        setFound(null);
    }

    useEffect(() => {
        if (found) {
            return;
        }

        if (!dirty) {
            forget(key);

            return;
        }

        const timer = window.setTimeout(() => {
            try {
                window.localStorage.setItem(
                    key,
                    JSON.stringify({ value, base, at: Date.now() }),
                );
            } catch {
                // Full or off: the form still works, it just isn't kept.
            }
        }, WRITE_DELAY_MS);

        return () => window.clearTimeout(timer);
    }, [key, value, dirty, base, found]);

    const restore = useCallback((): T | null => {
        const value = found?.value ?? null;
        setFound(null);

        return value;
    }, [found]);

    const discard = useCallback(() => {
        forget(key);
        setFound(null);
    }, [key]);

    const clear = useCallback(() => forget(key), [key]);

    return { found, restore, discard, clear };
}
