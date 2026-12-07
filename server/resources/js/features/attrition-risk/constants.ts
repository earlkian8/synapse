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
 * The quarterly questions' answers, least to most of the thing asked, so an answer's
 * code is its index (CheckInPulseQuestions; ADR 0115).
 */
export const PULSE_ANSWERS = {
    job_security: ['No', 'Yes'],
    work_life_balance: ['Difficult', 'Medium', 'Easy'],
    exhaustion: ['No', 'Sometimes', 'Yes'],
    physical_stress: ['No', 'Sometimes', 'Yes'],
    commitment: ['Low', 'Medium', 'High'],
    deserved_promotion: ['No', 'Yes'],
    environment_satisfaction: ['Low', 'Medium', 'High'],
    training_useful: ['No', 'Yes'],
} as const;

export type PulseInput = keyof typeof PULSE_ANSWERS;

export const PULSE_INPUTS = Object.keys(PULSE_ANSWERS) as PulseInput[];

/** A quarterly answer's code (0, 1, 2) as the person chose it ("Sometimes"). */
export function pulseAnswer(key: PulseInput, value: number | string): string {
    return PULSE_ANSWERS[key][Math.round(Number(value))] ?? String(value);
}

/**
 * What the attrition model reads (ADR 0115): two facts from the record and the eight
 * quarterly answers. `features` holds more than these — the promotion history, pay,
 * attendance, the team's check-ins — kept with every score so an organisation's own
 * model can learn them, but the general model does not read them.
 */
export const KEY_INPUTS: string[] = [
    'tenure_years',
    'trainings_3y',
    ...PULSE_INPUTS,
];

/** What the model read before the quarterly questions, for runs from then. */
export const EARLIER_INPUTS: string[] = [
    'employment_type',
    'tenure_years',
    'monthly_salary',
    'years_since_promotion',
    'ever_promoted',
    'overtime_hours_90d',
    'absences_90d',
    'lates_90d',
];

/**
 * Every input the attrition model has read, with friendly labels and formatters:
 * today's ten, and those of earlier runs. Only those present in an employee's
 * snapshot are shown as recorded; the rest are listed as "not on record" (or "not
 * answered") rather than presented as fact.
 */
export const INPUT_FIELDS: {
    key: string;
    label: string;
    format: (value: number | string) => string;
}[] = [
    {
        key: 'tenure_years',
        label: 'Time with the company',
        format: yearsInWords,
    },
    {
        key: 'trainings_3y',
        label: 'Training programmes, last 3 years',
        format: (v) =>
            Number(v) === 0
                ? 'None'
                : count(Math.round(Number(v)), 'programme'),
    },
    {
        key: 'job_security',
        label: 'Feels their job is secure',
        format: (v) => pulseAnswer('job_security', v),
    },
    {
        key: 'work_life_balance',
        label: 'Balancing work and life',
        format: (v) => pulseAnswer('work_life_balance', v),
    },
    {
        key: 'exhaustion',
        label: 'Mentally or emotionally exhausted',
        format: (v) => pulseAnswer('exhaustion', v),
    },
    {
        key: 'physical_stress',
        label: 'Physically strained by the work',
        format: (v) => pulseAnswer('physical_stress', v),
    },
    {
        key: 'commitment',
        label: 'Commitment to the company',
        format: (v) => pulseAnswer('commitment', v),
    },
    {
        key: 'deserved_promotion',
        label: 'Getting the promotion they deserve',
        format: (v) => pulseAnswer('deserved_promotion', v),
    },
    {
        key: 'environment_satisfaction',
        label: 'Satisfied with the work environment',
        format: (v) => pulseAnswer('environment_satisfaction', v),
    },
    {
        key: 'training_useful',
        label: 'Training has helped them',
        format: (v) => pulseAnswer('training_useful', v),
    },
    {
        key: 'employment_type',
        label: 'Employment type',
        format: (v) => EMPLOYMENT_TYPE_LABELS[String(v)] ?? String(v),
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
    {
        key: 'team_mood',
        label: 'Their team’s mood',
        format: (v) => `${Number(v).toFixed(1)} of 5`,
    },
    {
        key: 'team_engagement',
        label: 'Their team’s engagement',
        format: (v) => `${Number(v).toFixed(1)} of 6`,
    },
    {
        key: 'team_leave_thoughts',
        label: 'Their team often thinking of leaving',
        format: (v) => `${Math.round(Number(v) * 100)}%`,
    },
    {
        key: 'months_since_recognition',
        label: 'Time since last recognised',
        format: (v) => yearsInWords(Number(v) / 12),
    },
    {
        key: 'leave_days_365d',
        label: 'Leave taken, last 12 months',
        format: (v) => count(Math.round(Number(v)), 'day'),
    },
];

/**
 * The inputs a run's score read, in the order the page lists them: the model's own
 * (from the run's typical record) where the run says, else today's ten, or the
 * earlier eight for a run scored before the quarterly questions.
 */
export function inputsRead(
    run: { reference: { typical: Record<string, unknown> } | null },
    features: Record<string, number | string>,
): string[] {
    const typical = Object.keys(run.reference?.typical ?? {});

    if (typical.length > 0) {
        return INPUT_FIELDS.map((f) => f.key).filter((key) =>
            typical.includes(key),
        );
    }

    return 'employment_type' in features ? EARLIER_INPUTS : KEY_INPUTS;
}
