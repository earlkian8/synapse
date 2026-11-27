import type { CandidateEmailMoment, StageDraft, StageKind } from './types';

/**
 * The stage's meaning, in the plain-English terms a recruiter thinks in — no
 * open/won/lost jargon reaches the UI. Business logic still keys off `kind`.
 */
export const KIND_OPTIONS: { value: StageKind; label: string }[] = [
    { value: 'open', label: 'In progress' },
    { value: 'won', label: 'This is the Hired stage' },
    { value: 'lost', label: 'This is a Rejected / lost stage' },
];

export const KIND_LABELS: Record<StageKind, string> = {
    open: 'In progress',
    won: 'Hired stage',
    lost: 'Rejected / lost stage',
};

export const KIND_DOT: Record<StageKind, string> = {
    open: 'bg-indigo-400',
    won: 'bg-emerald-400',
    lost: 'bg-slate-400',
};

const draft = (name: string, kind: StageKind): StageDraft => ({
    name,
    kind,
    notify_applicant: true,
    applicant_message: '',
});

/** The classic 6-stage process — a fast starting point, not a hidden default. */
export const STANDARD_TEMPLATE: StageDraft[] = [
    draft('Applied', 'open'),
    draft('Screening', 'open'),
    draft('Interview', 'open'),
    draft('Offer', 'open'),
    draft('Hired', 'won'),
    draft('Rejected', 'lost'),
];

/**
 * Which candidate email a stage sends (ADR 0109). The first stage is where an
 * application lands, so it sends the "received" email; any other in-progress
 * stage sends "moved on".
 */
export function emailMomentFor(
    kind: StageKind,
    isEntry: boolean,
): CandidateEmailMoment {
    if (kind === 'won') {
        return 'hired';
    }

    if (kind === 'lost') {
        return 'rejected';
    }

    return isEntry ? 'received' : 'progress';
}

/** The moment, as the stage editor names it. */
export const EMAIL_MOMENT_LABELS: Record<CandidateEmailMoment, string> = {
    received: 'Application received',
    progress: 'Moved to this stage',
    hired: 'Selected for the role',
    rejected: 'Not moving forward',
};
