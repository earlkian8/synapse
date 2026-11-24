import { cn } from '@/lib/utils';
import { formatShortfall, MODEL_COPY } from '../constants';
import type { Graduation, Requirement } from '../types';

/** Whose model the results come from, as a pill. */
export function StagePill({ graduation }: { graduation: Graduation }) {
    const graduated = graduation.stage === 'graduated';

    return (
        <span
            className={cn(
                'rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                graduated
                    ? 'bg-emerald-500/15 text-emerald-800 dark:text-emerald-400'
                    : 'bg-muted text-foreground/80',
            )}
        >
            {graduated ? 'Using your own model' : 'Using the general model'}
        </span>
    );
}

/** A model trained here is waiting for someone to decide about it. */
export function decisionWaits(graduation: Graduation): boolean {
    return graduation.latest?.status === 'ready';
}

/** Something can be done now: a decision is waiting, or a model can be trained. */
export function canAct(graduation: Graduation): boolean {
    return (
        decisionWaits(graduation) ||
        (graduation.gate_open && graduation.stage !== 'graduated')
    );
}

/**
 * The requirement to name as "what's next": the actionable one furthest from
 * met, or — when only a derived or system requirement is left (the prediction
 * service being down, say) — the first one still unmet.
 */
export function nextRequirement(
    graduation: Graduation,
): Requirement | undefined {
    return (
        graduation.requirements.find(
            (requirement) => requirement.key === graduation.binding_key,
        ) ??
        graduation.requirements.find(
            (requirement) => requirement.status !== 'met',
        )
    );
}

/**
 * Where the page's results come from, and what is next, in a sentence or two — said
 * once on the page and once at the top of the modal, in the same words.
 */
export function stageLine(graduation: Graduation): string {
    const { scores, general } = MODEL_COPY[graduation.model];

    if (graduation.latest?.status === 'ready') {
        return graduation.latest.passed
            ? 'A model that learned from your own records did better than the general one. You can switch to it, or keep the general one.'
            : 'A model that learned from your own records was not clearly better. You can keep the current one, or use yours anyway.';
    }

    if (graduation.stage === 'graduated') {
        return graduation.active?.passed === false
            ? `These ${scores} come from a model that learned from your own records. It was not clearly better in its test, and was chosen anyway.`
            : `These ${scores} come from a model that learned from your own records, and did better for your people than the general one.`;
    }

    if (graduation.gate_open) {
        return `These ${scores} come from a general model that learned from ${general}. You now have enough records to train one on your own people and compare the two.`;
    }

    const next = nextRequirement(graduation);
    const shortfall = next ? formatShortfall(next) : null;

    return `These ${scores} come from a general model that learned from ${general}. With enough records of your own, you can train one on your own people.${
        next && shortfall
            ? ` Still needed: ${shortfall.charAt(0).toLowerCase()}${shortfall.slice(1)}.`
            : ''
    }`;
}
