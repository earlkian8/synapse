import type {
    ArtworkElementKey,
    Catalogue,
    CertificateContent,
    CertificateDesign,
    CertificateDraft,
    PixelSize,
} from '../../types';

/**
 * The company's own artwork as the editor holds it: its size for the print
 * check, and the upload in progress. Uploading also turns the page to the
 * artwork's shape, so the editor does it, not a panel.
 */
export type ArtworkControls = {
    size: PixelSize | null;
    uploading: boolean;
    error: string | null;
    /** What the upload changed to suit the artwork, said once. */
    note: string | null;
    upload: (file: File) => void;
    remove: () => void;
};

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
    artwork: ArtworkControls;
    /** The element picked on the artwork, shared with the page. */
    selected: ArtworkElementKey | null;
    setSelected: (key: ArtworkElementKey | null) => void;
};
