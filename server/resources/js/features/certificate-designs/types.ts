/**
 * Certificate designs (ADR 0111): a company's own look and words for the
 * certificates it gives — for completed training, for awards and for
 * employment. Shaped as the server sends them (`CertificateCatalogue`,
 * `CertificateTemplateResource`); a design always arrives complete.
 */

export type CertificateKind = 'training' | 'award' | 'employment';

export type LayoutKey =
    'heritage' | 'gala' | 'modern' | 'geometric' | 'minimal' | 'letter';

export type Orientation = 'landscape' | 'portrait';
export type PaperKey = 'a4' | 'letter';
export type BorderKey = 'none' | 'single' | 'double' | 'ornate';
export type SizeKey = 'sm' | 'md' | 'lg';
export type FontRole = 'heading' | 'name' | 'body';

export type DesignColors = {
    primary: string;
    accent: string;
    paper: string;
    ink: string;
};

/** How a certificate looks. */
export type CertificateDesign = {
    layout: LayoutKey;
    orientation: Orientation;
    paper: PaperKey;
    colors: DesignColors;
    fonts: Record<FontRole, string>;
    sizes: { title: SizeKey; name: SizeKey; body: SizeKey };
    border: BorderKey;
    background: { image: string | null; opacity: number };
    logo: { show: boolean; size: SizeKey };
    seal: { show: boolean; text: string };
    show: { qr: boolean; number: boolean; dates: boolean };
};

export type Signatory = {
    name: string;
    title: string;
    /** A picture uploaded for the company's designs, by its path. */
    signature: string | null;
};

/** What a certificate says, with `{{fields}}` filled for each person. */
export type CertificateContent = {
    title: string;
    subtitle: string;
    body: string;
    footer: string;
    signatories: Signatory[];
};

export type CertificateTemplate = {
    id: number;
    hashid: string;
    kind: CertificateKind;
    kind_label: string;
    name: string;
    is_default: boolean;
    design: CertificateDesign;
    content: CertificateContent;
    /** Picture links, by path. */
    assets: Record<string, string | null>;
    programs_count: number;
    award_types_count: number;
    created_by?: string | null;
    updated_at: string | null;
    is_archived: boolean;
    /** The design on the sample person, as a page. */
    sheet_url: string | null;
};

/** One design to choose from on a training program or an award type. */
export type CertificateDesignOption = {
    id: number;
    name: string;
    is_default: boolean;
};

export type KindSummary = {
    key: CertificateKind;
    label: string;
    singular: string;
    standard_url: string;
};

export type CertificatesPageProps = {
    designs: CertificateTemplate[];
    archivedDesigns: CertificateTemplate[];
    kinds: KindSummary[];
    can: { manage: boolean };
};

export type CatalogueLayout = {
    key: LayoutKey;
    label: string;
    description: string;
    orientation: Orientation;
    border: BorderKey;
};

export type CatalogueFont = {
    key: string;
    label: string;
    category: 'serif' | 'display' | 'script' | 'sans';
    /** Whether it may set paragraphs. */
    body: boolean;
    css: { family: string; url: string | null };
};

export type CataloguePalette = DesignColors & { key: string; label: string };

export type CatalogueField = { key: string; label: string };

/** Everything the editor offers (`CertificateCatalogue::forEditor()`). */
export type Catalogue = {
    kinds: { key: CertificateKind; label: string; singular: string }[];
    layouts: CatalogueLayout[];
    fonts: CatalogueFont[];
    palettes: CataloguePalette[];
    papers: { key: PaperKey; label: string }[];
    borders: { key: BorderKey; label: string }[];
    fields: Record<CertificateKind, CatalogueField[]>;
    standards: Record<
        CertificateKind,
        { design: CertificateDesign; content: CertificateContent }
    >;
    limits: {
        title: number;
        subtitle: number;
        body: number;
        footer: number;
        signatory: number;
        seal: number;
        signatories: number;
    };
};

/** A design being made or changed — what the editor saves. */
export type CertificateDraft = {
    kind: CertificateKind;
    name: string;
    is_default: boolean;
    design: CertificateDesign;
    content: CertificateContent;
};

export type CertificateDesignPageProps = {
    template: CertificateTemplate | null;
    draft: CertificateDraft;
    assets: Record<string, string | null>;
    catalogue: Catalogue;
    can: { manage: boolean };
};

/** A certificate drawn as a page, with its size in millimetres. */
export type CertificateSheet = {
    html: string;
    width: number;
    height: number;
};
