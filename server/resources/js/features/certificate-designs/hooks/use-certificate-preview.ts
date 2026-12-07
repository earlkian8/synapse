import { useEffect, useState } from 'react';
import { previewSheet } from '../api';
import type {
    CertificateContent,
    CertificateDesign,
    CertificateKind,
    CertificateSheet,
} from '../types';

type Answer = {
    /** Which design this drawing is of. */
    key: string;
    sheet: CertificateSheet | null;
    error: string | null;
};

/** How long the editor waits after the last change before drawing. */
const DEBOUNCE_MS = 400;

/**
 * The design on screen, drawn by the server a moment after the last change
 * (ADR 0111) — the very renderer every certificate prints with, so the preview
 * cannot drift from the PDF.
 *
 * Each drawing remembers what it was a drawing of, so "drawing" is simply "the
 * drawing on hand is of something else": no loading flag is set from the
 * effect, the last drawing stays on screen while the next is made, and a slow
 * reply to an older design can never replace a newer one (it is aborted).
 */
export function useCertificatePreview(
    kind: CertificateKind,
    design: CertificateDesign,
    content: CertificateContent,
    enabled = true,
) {
    const key = JSON.stringify([kind, design, content]);
    const [answer, setAnswer] = useState<Answer | null>(null);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const controller = new AbortController();
        const [askedKind, askedDesign, askedContent] = JSON.parse(key) as [
            CertificateKind,
            CertificateDesign,
            CertificateContent,
        ];

        const timer = window.setTimeout(() => {
            previewSheet(
                askedKind,
                askedDesign,
                askedContent,
                controller.signal,
            )
                .then((outcome) =>
                    setAnswer((previous) => ({
                        key,
                        // A failed drawing keeps the last good one on screen.
                        sheet: outcome.ok
                            ? outcome.value
                            : (previous?.sheet ?? null),
                        error: outcome.ok ? null : outcome.message,
                    })),
                )
                .catch(() => {
                    // Aborted — a newer drawing is already on its way.
                });
        }, DEBOUNCE_MS);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [key, enabled]);

    return {
        sheet: answer?.sheet ?? null,
        error: answer?.key === key ? answer.error : null,
        pending: answer?.key !== key,
    };
}
