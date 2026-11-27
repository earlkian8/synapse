import { createContext, useContext } from 'react';
import type { Application, PipelineStage } from './types';

/**
 * What the pipeline screen knows about emailing candidates (ADR 0109): the
 * posting's own switch and its stages (each with theirs). Provided once by the
 * pipeline page so the board, the table, the actions menu and the candidate
 * modal can all say — before a move — whether it will email the candidate.
 */
export type CandidateEmailing = {
    /** The posting's `notify_applicants`. */
    enabled: boolean;
    /** Every stage of the posting's pipeline, in order. */
    stages: PipelineStage[];
};

export const CandidateEmailContext = createContext<CandidateEmailing>({
    enabled: false,
    stages: [],
});

export function useCandidateEmailing(): CandidateEmailing {
    return useContext(CandidateEmailContext);
}

/**
 * Why moving this candidate to `to` would *not* email them, or null when it
 * would. Mirrors `CandidateEmails::skipReason()` on the server, which has the
 * final say; this is only so the screen can tell the recruiter in advance.
 */
export function emailBlocker(
    emailing: CandidateEmailing,
    application: Pick<Application, 'stage_id'> & {
        applicant: { email: string | null } | null;
    },
    to: PipelineStage | null | undefined,
): string | null {
    if (!to) {
        return 'No such stage.';
    }

    if (!application.applicant?.email) {
        return 'No email address on file.';
    }

    if (!emailing.enabled) {
        return 'Candidate emails are off for this posting.';
    }

    if (to.notify_applicant === false) {
        return `The ${to.name} stage doesn't email candidates.`;
    }

    const from = emailing.stages.find((s) => s.id === application.stage_id);

    if (from?.id === to.id) {
        return 'Already at that stage.';
    }

    if (
        from?.kind === 'open' &&
        to.kind === 'open' &&
        to.position < from.position
    ) {
        return 'A step back is a correction — not emailed.';
    }

    return null;
}

/** The stage a rejection lands on: the pipeline's first lost stage. */
export function defaultLostStage(
    stages: PipelineStage[],
): PipelineStage | undefined {
    return stages.find((s) => s.kind === 'lost');
}

/** The pipeline's hired stage. */
export function wonStage(stages: PipelineStage[]): PipelineStage | undefined {
    return stages.find((s) => s.kind === 'won');
}
