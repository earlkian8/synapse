import type {
    BandTone,
    EvaluationPeriodOption,
    RatingBand,
    ResultDisplay,
    ReviewTemplateOption,
    ScaleLevel,
    ScaleType,
} from '@/features/performance/types';

/** A reusable measurement instrument the tenant defines once. */
export type RatingScaleOption = {
    id: number;
    hashid: string;
    name: string;
    description: string | null;
    type: ScaleType;
    min: number;
    max: number;
    step: number;
    levels: ScaleLevel[] | null;
    is_default: boolean;
    is_archived: boolean;
    /** "1–5", "0–100%", "5 levels" — the instrument in three words. */
    descriptor: string;
    usage_count: number;
};

/** A catalogue criterion: what is measured, and on which scale. */
export type KpiCriterion = {
    id: number;
    hashid: string;
    name: string;
    description: string | null;
    weight: number;
    rating_scale_id: number | null;
    scale_name: string | null;
    scale_descriptor: string | null;
    is_active: boolean;
    is_archived: boolean;
    usage_count: number;
};

/** The populations a framework's eligibility rule can name. */
export type AudienceOptions = Record<
    'department' | 'position' | 'employment_type',
    { value: string; label: string }[]
>;

/** A ready-made rating scale from the starter library (ADR 0110). */
export type LibraryScale = {
    name: string;
    description: string;
    type: ScaleType;
    min: number;
    max: number;
    step: number;
    levels: ScaleLevel[] | null;
    descriptor: string;
    /** The company already has a scale of this name. */
    installed: boolean;
};

/** A ready-made criterion, measured on a library scale. */
export type LibraryCriterion = {
    key: string;
    name: string;
    description: string;
    weight: number;
    scale: string;
    scale_descriptor: string | null;
    installed: boolean;
};

/** A ready-made appraisal framework, with every line it measures. */
export type LibraryFramework = {
    key: string;
    name: string;
    description: string;
    scale: string;
    result_display: ResultDisplay;
    sections: {
        key: string;
        name: string;
        description: string;
        weight: number;
    }[];
    items: {
        criterion: string;
        section: string;
        weight: number;
        name: string;
        description: string;
        scale: string;
    }[];
    installed: boolean;
};

/** What can be taken ready-made instead of written (ADR 0110). */
export type PerformanceLibrary = {
    scales: LibraryScale[];
    criteria: LibraryCriterion[];
    frameworks: LibraryFramework[];
};

export type KpiSetupPageProps = {
    templates: ReviewTemplateOption[];
    archivedTemplates: ReviewTemplateOption[];
    scales: RatingScaleOption[];
    archivedScales: RatingScaleOption[];
    criteria: KpiCriterion[];
    archivedCriteria: KpiCriterion[];
    periods: EvaluationPeriodOption[];
    archivedPeriods: EvaluationPeriodOption[];
    audiences: AudienceOptions;
    tones: BandTone[];
    defaultBands: RatingBand[];
    library: PerformanceLibrary;
    can: { manage: boolean };
};
