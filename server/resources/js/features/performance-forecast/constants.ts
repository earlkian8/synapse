import type { GroupCopy } from '@/features/prediction-insights/components/people-groups';
import type { ForecastBand } from './types';

export const BAND_LABELS: Record<ForecastBand, string> = {
    exceeds: 'Exceeds',
    on_track: 'On track',
    below: 'Below target',
};

export const BAND_STYLES: Record<ForecastBand, string> = {
    exceeds:
        'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    on_track: 'border-sky-500/30 bg-sky-500/10 text-sky-700 dark:text-sky-400',
    below: 'border-amber-500/30 bg-amber-500/10 text-amber-800 dark:text-amber-400',
};

/** Each band as the end of "lands …", e.g. "lands above expectations". */
export const BAND_PHRASES: Record<ForecastBand, string> = {
    exceeds: 'above expectations',
    on_track: 'on track',
    below: 'below target',
};

/**
 * The bands as the page presents them, best first: what each asks of the reader, and
 * what being in it means.
 */
export const BAND_GROUPS: readonly GroupCopy<ForecastBand>[] = [
    {
        key: 'exceeds',
        label: BAND_LABELS.exceeds,
        todo: 'Expected to do very well',
        meaning:
            'Their next appraisal is expected to be 80 or higher. Think about giving them more responsibility.',
        fill: 'bg-emerald-600',
    },
    {
        key: 'on_track',
        label: BAND_LABELS.on_track,
        todo: 'Expected to meet the target',
        meaning: 'Their next appraisal is expected to be between 60 and 79.',
        fill: 'bg-sky-600',
    },
    {
        key: 'below',
        label: BAND_LABELS.below,
        todo: 'Plan support early',
        meaning:
            'Their next appraisal is expected to be under 60. Help given before the review starts can still change it.',
        fill: 'bg-amber-600',
    },
];

/** Format a 0–1 confidence as a percentage, e.g. "80%". */
export function formatConfidence(confidence: number | null): string {
    return confidence === null ? '—' : `${Math.round(confidence * 100)}%`;
}

/**
 * Words for a confidence — the chance the next rating lands in the forecast's
 * band. Near a band's edge it is honestly close to a coin flip.
 */
export function confidenceLabel(confidence: number): string {
    if (confidence >= 0.8) {
        return 'Likely';
    }

    if (confidence >= 0.6) {
        return 'More likely than not';
    }

    return 'Could go either way';
}

/** A forecast's range, e.g. "60–75", or null for runs made before ranges. */
export function formatRange(
    low: number | null,
    high: number | null,
): string | null {
    return low === null || high === null
        ? null
        : `${Math.round(low)}–${Math.round(high)}`;
}
