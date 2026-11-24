import type { GroupCopy } from '@/features/prediction-insights/components/people-groups';
import type { ReadinessBasis, ReadinessTier } from './types';

/**
 * The reference workforce's promotion rate — what "average" means below. Mirrors
 * `base_rate` in the promotion model's contract
 * (model/artifacts/promotion/feature_contract.json); the tiers are multiples of it.
 */
export const REFERENCE_PROMOTION_RATE = 0.1;

export const TIER_LABELS: Record<ReadinessTier, string> = {
    high: 'High',
    medium: 'Medium',
    low: 'Low',
};

export const TIER_STYLES: Record<ReadinessTier, string> = {
    high: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    medium: 'border-amber-500/30 bg-amber-500/10 text-amber-800 dark:text-amber-400',
    low: 'border-slate-500/25 bg-slate-500/10 text-slate-700 dark:text-slate-300',
};

/**
 * The tiers as the page presents them, most ready first: what each asks of the
 * reader, and what being in it means.
 */
export const READINESS_GROUPS: readonly GroupCopy<ReadinessTier>[] = [
    {
        key: 'high',
        label: 'High readiness',
        todo: 'Ready to consider',
        meaning:
            'People with appraisals like theirs were promoted at least twice as often as usual.',
        fill: 'bg-emerald-600',
    },
    {
        key: 'medium',
        label: 'Medium readiness',
        todo: 'Getting there',
        meaning:
            'People with appraisals like theirs were promoted as often as usual, or more. A strong next appraisal could make them ready.',
        fill: 'bg-amber-600',
    },
    {
        key: 'low',
        label: 'Low readiness',
        todo: 'Not yet',
        meaning:
            'People with appraisals like theirs were promoted less often than usual. Open someone to see what their next appraisal needs.',
        fill: 'bg-slate-500',
    },
];

/** What a basis means for how far the result can be taken. */
export const BASIS_NOTES: Record<ReadinessBasis, string> = {
    two_appraisals:
        'It looked at the latest completed appraisal, and how much it changed from the one before.',
    latest_appraisal:
        'Only one completed appraisal is on record, so the system cannot yet see whether their work is improving. The result will be surer after the next one.',
};

/** A probability as a percentage, e.g. "12.4%" — never a false "0%". */
export function formatProbability(probability: number): string {
    if (probability < 0.001) {
        return 'under 0.1%';
    }

    return `${(probability * 100).toFixed(probability < 0.1 ? 1 : 0)}%`;
}

/** A signed change in appraisal points, e.g. "+3.0 points". */
export function formatChange(points: number): string {
    return `${points >= 0 ? '+' : '−'}${Math.abs(points).toFixed(1)} points`;
}
