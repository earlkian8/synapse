import type { GroupCopy } from '@/features/prediction-insights/components/people-groups';
import { count, yearsInWords } from '@/features/prediction-insights/lib';
import type { RiskTier } from './types';

export const TIER_LABELS: Record<RiskTier, string> = {
    high: 'High risk',
    medium: 'At watch',
    low: 'Stable',
};

/** What being in a tier means about the record, in a sentence. */
export const TIER_MEANINGS: Record<RiskTier, string> = {
    high: 'Their record looks a lot like the records of people who resigned. It is a reason to talk, not proof that they will leave.',
    medium: 'Their record has some things in common with people who resigned, and some with people who stayed.',
    low: 'Their record looks like the records of people who stayed.',
};

/**
 * Risk tier styles. Note the palette is INVERTED versus Promotion Readiness:
 * here a high score is a bad outcome, so high → rose, low → emerald.
 */
export const TIER_STYLES: Record<RiskTier, string> = {
    high: 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-400',
    medium: 'border-amber-500/30 bg-amber-500/10 text-amber-800 dark:text-amber-400',
    low: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
};

/**
 * The tiers as the page presents them, most pressing first: what each asks of the
 * reader, and what being in it means.
 */
export const RISK_GROUPS: readonly GroupCopy<RiskTier>[] = [
    {
        key: 'high',
        label: TIER_LABELS.high,
        todo: 'Talk to them this week',
        meaning:
            'Their records look a lot like the records of people who resigned. Talk to these people first.',
        fill: 'bg-rose-600',
    },
    {
        key: 'medium',
        label: TIER_LABELS.medium,
        todo: 'Check in when you can',
        meaning:
            'Some signs, but not strong ones. The ones at the top of this list come first.',
        fill: 'bg-amber-600',
    },
    {
        key: 'low',
        label: TIER_LABELS.low,
        todo: 'Nothing to do now',
        meaning: 'Their records look like the records of people who stayed.',
        fill: 'bg-emerald-600',
    },
];

const EMPLOYMENT_TYPE_LABELS: Record<string, string> = {
    regular: 'Regular',
    probationary: 'Probationary',
    part_time: 'Part-time',
    contractual: 'Contractual',
};

/**
 * Every input the attrition model takes, with friendly labels and formatters —
 * the same eight questions the survey it learned from asked. Only those present
 * in an employee's snapshot are shown as recorded; the rest were imputed and are
 * listed as "not on record" rather than presented as fact.
 */
export const INPUT_FIELDS: {
    key: string;
    label: string;
    format: (value: number | string) => string;
}[] = [
    {
        key: 'employment_type',
        label: 'Employment type',
        format: (v) => EMPLOYMENT_TYPE_LABELS[String(v)] ?? String(v),
    },
    {
        key: 'tenure_years',
        label: 'Time with the company',
        format: yearsInWords,
    },
    {
        key: 'monthly_salary',
        label: 'Monthly salary',
        format: (v) =>
            `₱${Number(v).toLocaleString(undefined, { maximumFractionDigits: 0 })}`,
    },
    {
        key: 'years_since_promotion',
        label: 'Time since last promotion',
        format: yearsInWords,
    },
    {
        key: 'ever_promoted',
        label: 'Promoted here before',
        format: (v) => (Number(v) > 0 ? 'Yes' : 'Never'),
    },
    {
        key: 'overtime_hours_90d',
        label: 'Overtime, last 3 months',
        format: (v) => count(Math.round(Number(v)), 'hour'),
    },
    {
        key: 'absences_90d',
        label: 'Absences, last 3 months',
        format: (v) => count(Math.round(Number(v)), 'day'),
    },
    {
        key: 'lates_90d',
        label: 'Late arrivals, last 3 months',
        format: (v) => count(Math.round(Number(v)), 'time'),
    },
];
