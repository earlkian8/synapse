import type {
    Catalogue,
    CertificateContent,
    CertificateDesign,
    CertificateDraft,
} from '../../types';

/** What every panel of the editor is given. */
export type PanelProps = {
    draft: CertificateDraft;
    catalogue: Catalogue;
    setDesign: (change: Partial<CertificateDesign>) => void;
    setContent: (change: Partial<CertificateContent>) => void;
    /** Validation errors by dotted key: `design.colors.primary`, `content.body`. */
    errors: Record<string, string>;
    /** Picture links by path, for pictures chosen in this editor or saved. */
    assets: Record<string, string | null>;
    addAsset: (path: string, url: string | null) => void;
    disabled: boolean;
};
