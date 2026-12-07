import type { CertificateKind } from './types';

/**
 * Endpoint map for Company Setup → Certificates (ADR 0111).
 * Mirrors the named routes in routes/setup.php (certificates.*). Designs are
 * addressed by hashid; restore / force-delete take it as a string.
 */
export const certificateDesignRoutes = {
    index: '/setup/certificates',
    create: (kind: CertificateKind, from?: string) =>
        `/setup/certificates/create?kind=${kind}${from ? `&from=${from}` : ''}`,
    store: '/setup/certificates',
    edit: (hashid: string) => `/setup/certificates/${hashid}`,
    update: (hashid: string) => `/setup/certificates/${hashid}`,
    duplicate: (hashid: string) => `/setup/certificates/${hashid}/duplicate`,
    makeDefault: (hashid: string) => `/setup/certificates/${hashid}/default`,
    destroy: (hashid: string) => `/setup/certificates/${hashid}`,
    restore: (hashid: string) => `/setup/certificates/${hashid}/restore`,
    forceDelete: (hashid: string) => `/setup/certificates/${hashid}/force`,
    /** The unsaved design on the sample person — writes nothing. */
    preview: '/setup/certificates/preview',
    previewPdf: '/setup/certificates/preview/pdf',
    /** A signature or a background, kept as it is chosen. */
    assets: '/setup/certificates/assets',
} as const;
