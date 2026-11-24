import type {
    Comparison,
    FieldState,
    ModelKey,
    Requirement,
    RequirementGroup,
    RequirementStatus,
    Stage,
} from './types';

/** The three stages, in order. */
export const STAGE_ORDER: Stage[] = ['provisional', 'collecting', 'graduated'];

/**
 * Each stage in plain words. The labels name what is *scoring*, which is the
 * question a reader actually has — not the lifecycle's internal vocabulary.
 */
export const STAGE_COPY: Record<Stage, { label: string; description: string }> =
    {
        provisional: {
            label: 'General model',
            description:
                'Results come from what was learned at other workplaces. None of your own records can be used yet.',
        },
        collecting: {
            label: 'Collecting your records',
            description:
                'Still the general model, while your own records build up.',
        },
        graduated: {
            label: 'Your own model',
            description:
                'Results come from a model that learned from your own records.',
        },
    };

/** Per-surface wording, so every sentence names what this page actually scores. */
export const MODEL_COPY: Record<
    ModelKey,
    {
        /** The page the surface lives on. */
        page: string;
        /** "readiness scores" — what the page shows. */
        scores: string;
        /** Where the general model's data came from. */
        general: string;
        /** What its own model learns from. */
        learnsFrom: string;
        /** What "the rarer outcome" is for its check. */
        outcome: string;
    }
> = {
    promotion: {
        page: 'Promotion Readiness',
        scores: 'results',
        general: 'workforce records at other organisations',
        learnsFrom: 'who has actually been promoted here',
        outcome: 'promoted',
    },
    performance: {
        page: 'Performance Forecast',
        scores: 'forecasts',
        general: 'workforce records at other organisations',
        learnsFrom:
            'how ratings here have actually moved from one cycle to the next',
        outcome: 'next rating',
    },
    attrition: {
        page: 'Attrition Risk',
        scores: 'results',
        general: 'a survey of workers at other employers',
        learnsFrom: 'who has actually resigned here',
        outcome: 'resigned',
    },
};

export const STATUS_LABELS: Record<RequirementStatus, string> = {
    met: 'Done',
    progressing: 'In progress',
    waiting: 'Not started',
};

/**
 * A locked gate is the system working, not an error — so nothing here reaches for
 * a destructive red. Status always ships with an icon and a label, never colour
 * alone.
 */
export const STATUS_STYLES: Record<RequirementStatus, string> = {
    met: 'text-emerald-600 dark:text-emerald-400',
    progressing: 'text-amber-600 dark:text-amber-400',
    waiting: 'text-muted-foreground',
};

export const GROUP_COPY: Record<
    RequirementGroup,
    { label: string; hint: string }
> = {
    volume: {
        label: 'Enough records',
        hint: 'It needs plenty of real examples from your company to learn from.',
    },
    quality: {
        label: 'Records it can rely on',
        hint: 'The records have to mean the same thing from one to the next.',
    },
    system: {
        label: 'The system',
        hint: 'What has to be running.',
    },
};

/** Groups in display order. */
export const GROUP_ORDER: RequirementGroup[] = ['volume', 'quality', 'system'];

/**
 * Field states, ordered so the reader meets what works before what is missing.
 */
export const FIELD_STATE_ORDER: FieldState[] = [
    'supplied',
    'learned',
    'available',
    'missing',
];

export const FIELD_STATE_LABELS: Record<FieldState, string> = {
    supplied: 'Used in every result',
    learned: 'Kept for your own model',
    available: 'Recorded, but not used',
    missing: 'Not recorded anywhere',
};

export const FIELD_STATE_HINTS: Record<FieldState, string> = {
    supplied: 'Read from your records on every run.',
    learned:
        'Kept with every result. The general model cannot use these, but a model of your own can.',
    available: 'On record, and left out for the reason given.',
    missing: 'Not kept anywhere in the system.',
};

export const FIELD_STATE_STYLES: Record<FieldState, string> = {
    supplied:
        'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    learned:
        'border-indigo-500/30 bg-indigo-500/10 text-indigo-700 dark:text-indigo-300',
    available:
        'border-[#0ABFBF]/30 bg-[#0ABFBF]/10 text-teal-700 dark:text-[#0ABFBF]',
    missing:
        'border-sidebar-border/70 bg-muted text-muted-foreground dark:border-sidebar-border',
};

/** Pick the singular or plural wording for a count. */
export function pluralise(
    amount: number,
    unit: string,
    unitOne: string,
): string {
    return amount === 1 ? unitOne : unit;
}

/** "14 of 100 needed", "150 (100 needed)", "72% of 80% needed", or "Ready" / "Not ready". */
export function formatProgress(requirement: Requirement): string {
    const { current, required, format } = requirement;
    const met = current >= required;

    if (format === 'check') {
        return met ? 'Ready' : 'Not ready';
    }

    const [have, need] =
        format === 'percent'
            ? [`${formatNumber(current)}%`, `${formatNumber(required)}%`]
            : [current.toLocaleString(), required.toLocaleString()];

    return met ? `${have} (${need} needed)` : `${have} of ${need} needed`;
}

/** What is still missing, in words: "86 more promotions", "8 points to go". */
export function formatShortfall(requirement: Requirement): string | null {
    const { current, required, format, unit, unit_one } = requirement;

    if (current >= required) {
        return null;
    }

    if (format === 'check') {
        return 'Not available right now';
    }

    if (format === 'percent') {
        return `${formatNumber(required - current)} percentage points to go`;
    }

    const remaining = Math.ceil(required - current);

    return `${remaining.toLocaleString()} more ${pluralise(remaining, unit, unit_one)}`;
}

function formatNumber(value: number): string {
    return Number.isInteger(value) ? String(value) : value.toFixed(1);
}

/** "27 Sep 2026". */
export function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

/**
 * How each surface's check is read aloud. The measure differs per surface — the right
 * one for what it predicts — so each has its own sentence, with the technical name
 * and number kept for "See the numbers".
 */
export const COMPARISON_COPY: Record<
    Comparison['metric'],
    {
        /** How your model and the general one did, in words. */
        sentence: ((own: number, general: number) => string) | null;
        label: string;
        explain: string;
        format: (value: number) => string;
        baseline: string;
    }
> = {
    brier: {
        sentence: null,
        label: 'Prediction error',
        explain:
            'How far the predicted chances of promotion were from what actually happened. Lower is better.',
        format: (v) => v.toFixed(3),
        baseline: 'Assuming everyone has your usual promotion rate',
    },
    mae: {
        sentence: (own, general) =>
            `Your model was off by ${own.toFixed(1)} points out of 100 on average. The general model was off by ${general.toFixed(1)}.`,
        label: 'Average miss',
        explain:
            'How far forecasts were from the rating that actually followed, in points. Lower is better.',
        format: (v) => `${v.toFixed(1)} pts`,
        baseline: 'Repeating each person’s last rating',
    },
    roc_auc: {
        sentence: (own, general) =>
            `Given one person who resigned and one who stayed, your model picked the right one ${Math.round(own * 100)} times out of 100. The general model did so ${Math.round(general * 100)} times.`,
        label: 'Tells leavers from stayers',
        explain:
            'How often someone who resigned was ranked above someone who stayed. 50% is a coin flip. Higher is better.',
        format: (v) => `${Math.round(v * 100)}%`,
        baseline: 'A coin flip',
    },
};

/** What the check showed, in up to three sentences anyone can follow. */
export function comparisonInWords(comparison: Comparison): string[] {
    const { sentence } = COMPARISON_COPY[comparison.metric];
    const { local, reference, wins_over_reference: wins } = comparison;
    const lines: string[] = [];

    if (sentence && local !== undefined && reference !== undefined) {
        lines.push(sentence(local, reference));
    }

    if (wins !== undefined) {
        lines.push(
            `In 100 repeated tests on your own people, your model did better than the general one ${Math.round(wins * 100)} times. It is recommended when it does so at least ${Math.round(comparison.required_share * 100)} times.`,
        );
    }

    return lines;
}
