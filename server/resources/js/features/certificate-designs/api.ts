import { certificateDesignRoutes } from './routes';
import type {
    CertificateContent,
    CertificateDesign,
    CertificateKind,
    CertificateSheet,
} from './types';

export type Outcome<T> =
    { ok: true; value: T } | { ok: false; message: string };

/** Read Laravel's XSRF cookie so a plain fetch passes CSRF verification. */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** Why a request failed, in words to show beside what asked for it. */
async function failure(response: Response, fallback: string): Promise<string> {
    if (response.status === 419) {
        return 'Your session expired. Refresh the page and try again.';
    }

    if (response.status === 429) {
        return 'That was a lot at once. Wait a moment and try again.';
    }

    const data = (await response.json().catch(() => null)) as {
        message?: string;
        errors?: Record<string, string[]>;
    } | null;
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;

    return response.status === 422
        ? (first ?? data?.message ?? fallback)
        : fallback;
}

function post(
    url: string,
    body: BodyInit,
    json: boolean,
    signal?: AbortSignal,
) {
    return fetch(url, {
        method: 'POST',
        headers: {
            'X-XSRF-TOKEN': xsrfToken(),
            Accept: json
                ? 'application/json'
                : 'application/pdf, application/json',
            ...(typeof body === 'string'
                ? { 'Content-Type': 'application/json' }
                : {}),
        },
        credentials: 'same-origin',
        signal,
        body,
    });
}

/**
 * The design on screen, unsaved, drawn on the sample person by the same
 * renderer every certificate prints with. Writes nothing.
 */
export async function previewSheet(
    kind: CertificateKind,
    design: CertificateDesign,
    content: CertificateContent,
    signal?: AbortSignal,
): Promise<Outcome<CertificateSheet>> {
    let response: Response;

    try {
        response = await post(
            certificateDesignRoutes.preview,
            JSON.stringify({ kind, design, content }),
            true,
            signal,
        );
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            throw error;
        }

        return {
            ok: false,
            message: 'Couldn’t reach the server to draw the preview.',
        };
    }

    if (!response.ok) {
        return {
            ok: false,
            message: await failure(response, 'The preview couldn’t be drawn.'),
        };
    }

    return { ok: true, value: (await response.json()) as CertificateSheet };
}

/**
 * The design on screen as the PDF it would print as — a link to it, kept in
 * the browser.
 */
export async function previewPdf(
    kind: CertificateKind,
    design: CertificateDesign,
    content: CertificateContent,
): Promise<Outcome<string>> {
    let response: Response;

    try {
        response = await post(
            certificateDesignRoutes.previewPdf,
            JSON.stringify({ kind, design, content }),
            false,
        );
    } catch {
        return {
            ok: false,
            message: 'Couldn’t reach the server to make the PDF.',
        };
    }

    if (!response.ok) {
        return {
            ok: false,
            message: await failure(response, 'The PDF couldn’t be made.'),
        };
    }

    return { ok: true, value: URL.createObjectURL(await response.blob()) };
}

/** What a design's picture is for: the artwork is kept larger, ready to print. */
export type AssetPurpose = 'signature' | 'background' | 'artwork';

export type UploadedAsset = {
    path: string;
    url: string | null;
    /** For artwork: its size in pixels, as kept. */
    width?: number;
    height?: number;
};

/**
 * Keep a picture for the design — a signature, the page's background or the
 * company's own artwork — so the preview can show it before the design is
 * saved.
 */
export async function uploadAsset(
    file: File,
    purpose: AssetPurpose = 'signature',
): Promise<Outcome<UploadedAsset>> {
    const body = new FormData();
    body.append('file', file);
    body.append('purpose', purpose);

    let response: Response;

    try {
        response = await post(certificateDesignRoutes.assets, body, true);
    } catch {
        return {
            ok: false,
            message: 'Couldn’t reach the server to upload it.',
        };
    }

    if (!response.ok) {
        return {
            ok: false,
            message: await failure(
                response,
                response.status === 413
                    ? 'That picture is too large to upload.'
                    : 'The picture couldn’t be uploaded.',
            ),
        };
    }

    return { ok: true, value: (await response.json()) as UploadedAsset };
}
