/** What a stage means to the business logic — never its (arbitrary) name. */
export type StageKind = 'open' | 'won' | 'lost';

export type PipelineStage = {
    id: number;
    name: string;
    kind: StageKind;
    position: number;
    /** Whether reaching this stage emails the candidate (ADR 0109). */
    notify_applicant: boolean;
    /** The stage's own words to the candidate; null uses the standard ones. */
    applicant_message: string | null;
};

/**
 * A stage row while it's being edited. A saved stage keeps its `id` all the way
 * to the server, which is how a kept stage is told from a new one — without it
 * every save would drop and re-create every stage, and a stage candidates sit
 * on can't be dropped.
 */
export type StageDraft = {
    id?: number;
    name: string;
    kind: StageKind;
    /** Left out (the setup wizard's blueprints), the server keeps or defaults it. */
    notify_applicant?: boolean;
    applicant_message?: string;
};

/** Which of the four candidate emails a stage sends, by what it means. */
export type CandidateEmailMoment =
    'received' | 'progress' | 'hired' | 'rejected';

/** The candidate-email settings the editor needs from the server (ADR 0109). */
export type CandidateEmailSettings = {
    /** The standard wording per moment, used when a stage has none of its own. */
    defaults: Record<CandidateEmailMoment, string>;
    /** What a message may say, filled in as the email is sent. */
    placeholders: string[];
    /** The longest message a stage may carry. */
    max: number;
};

/** A tenant-defined hiring process a job posting can be assigned to. */
export type Pipeline = {
    id: number;
    hashid: string;
    name: string;
    is_default: boolean;
    stages: PipelineStage[];
    postings_count: number;
    created_human: string | null;
};

export type PipelinesPageProps = {
    pipelines: Pipeline[];
    can: { configure: boolean };
    candidate_emails: CandidateEmailSettings;
};
