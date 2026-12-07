import {
    capitalise,
    count,
    yearsInWords,
} from '@/features/prediction-insights/lib';
import { pulseAnswer } from './constants';
import type { ReadingKind, RiskIndicatorReading, RiskScore } from './types';

/**
 * The readings as a reader would name them, each a feeling. The emotional ones (ADR
 * 0115) are the person's own quarterly answers, which they were told HR would see.
 * The behavioural ones (ADRs 0101, 0102) are what work records hint at: signs, not
 * measurements, and no one's own monthly check-in answer is ever read for them, only
 * their team's shown result.
 */
const SIGN_LABELS: Record<string, string> = {
    strain: 'Worn down by work',
    job_insecurity: 'Unsure their job is safe',
    weak_commitment: 'Losing attachment to the company',
    passed_over: 'Feeling passed over',
    workplace_discomfort: 'Unhappy with their surroundings at work',
    stalled_growth: 'Not growing',
    withdrawal: 'Pulling away from work',
    career_stagnation: 'Feeling stuck in their role',
    workload_strain: 'Too much work',
    effort_reward: 'Working hard for little in return',
    team_mood: 'Low mood in their team',
    recognition_gap: 'Not being recognised',
    rest: 'Not getting enough rest',
};

/** How clear a sign is, by its place among its levels. */
export const SIGN_STRENGTHS = [
    'No sign',
    'Slight sign',
    'Clear sign',
    'Strong sign',
] as const;

/** From here on a sign is worth asking about. */
const NOTABLE = 2;

export type Sign = {
    key: string;
    label: string;
    /** Their own answers, or their record (every reading before ADR 0115). */
    kind: ReadingKind;
    /** 0–3, an index into `SIGN_STRENGTHS`. */
    strength: number;
    /** What on the record it was read from, without a full stop. */
    detail: string;
    reading: RiskIndicatorReading;
};

/** Every sign read from the record, clearest first. */
export function readSigns(score: RiskScore): Sign[] {
    return (score.explanation?.indicators ?? [])
        .flatMap((reading) => {
            const label = SIGN_LABELS[reading.key];
            const detail = signDetail(reading);

            return label && detail
                ? [
                      {
                          key: reading.key,
                          label,
                          kind: reading.kind ?? 'behavioural',
                          // A two-level reading ("Insecure") is strong at its
                          // second level; older runs had only the rank.
                          strength: Math.min(
                              SIGN_STRENGTHS.length - 1,
                              reading.strength ?? reading.rank,
                          ),
                          detail,
                          reading,
                      },
                  ]
                : [];
        })
        .sort((a, b) => b.strength - a.strength);
}

/** The signs clear enough to be worth asking about, clearest first. */
export function notableSigns(score: RiskScore): Sign[] {
    return readSigns(score).filter((sign) => sign.strength >= NOTABLE);
}

/** What a sign was read from, as a sentence about the person. */
function signDetail(reading: RiskIndicatorReading): string | null {
    const inputs = reading.inputs;
    const number = (key: string) =>
        inputs[key] === undefined ? null : Number(inputs[key]);

    const code = (key: string) => {
        const n = number(key);

        return n === null ? null : Math.round(n);
    };

    switch (reading.key) {
        case 'strain': {
            const exhaustion = code('exhaustion');
            const physical = code('physical_stress');
            const balance = code('work_life_balance');

            if (exhaustion === null || physical === null || balance === null) {
                return null;
            }

            const tired = [
                'not mentally exhausted',
                'sometimes mentally exhausted',
                'mentally exhausted',
            ][exhaustion];
            const strained = [
                'not physically strained',
                'sometimes physically strained',
                'physically strained',
            ][physical];

            return `Says they are ${tired} and ${strained}, and that balancing work and life is ${pulseAnswer('work_life_balance', balance).toLowerCase()}`;
        }

        case 'job_insecurity':
            return code('job_security') === null
                ? null
                : code('job_security') === 1
                  ? 'Says their job feels secure'
                  : 'Says their job does not feel secure';

        case 'weak_commitment': {
            const c = code('commitment');

            return c === null
                ? null
                : `Says their commitment to the company is ${['low', 'moderate', 'strong'][c]}`;
        }

        case 'passed_over':
            return code('deserved_promotion') === null
                ? null
                : code('deserved_promotion') === 1
                  ? 'Feels they are getting the promotion they deserve'
                  : 'Feels they are not getting the promotion they deserve';

        case 'workplace_discomfort': {
            const c = code('environment_satisfaction');

            return c === null
                ? null
                : `${['Dissatisfied', 'Somewhat satisfied', 'Satisfied'][c]} with the work environment`;
        }

        case 'stalled_growth': {
            const programmes = code('trainings_3y');
            const useful = code('training_useful');

            if (programmes === null || useful === null) {
                return null;
            }

            return `${programmes === 0 ? 'No training programmes' : count(programmes, 'training programme')} in 3 years, and says training ${useful === 1 ? 'has helped' : 'has not helped'}`;
        }

        case 'withdrawal': {
            const days = Math.round(number('absences_90d') ?? 0);
            const times = Math.round(number('lates_90d') ?? 0);

            if (days === 0 && times === 0) {
                return 'Never absent or late in the last 3 months';
            }

            const parts = [
                ...(days > 0 ? [`absent ${count(days, 'day')}`] : []),
                ...(times > 0 ? [`late ${count(times, 'time')}`] : []),
            ];

            return capitalise(`${parts.join(' and ')} in the last 3 months`);
        }

        case 'career_stagnation': {
            const wait = number('years_since_promotion');

            if (wait === null) {
                return null;
            }

            return (number('ever_promoted') ?? 0) > 0
                ? `Last promoted ${yearsInWords(wait)} ago`
                : `Here ${yearsInWords(wait)}, never promoted`;
        }

        case 'workload_strain': {
            const hours = Math.round(number('overtime_hours_90d') ?? 0);

            return hours === 0
                ? 'No overtime in the last 3 months'
                : `${count(hours, 'hour')} of overtime in the last 3 months`;
        }

        case 'effort_reward': {
            const hours = Math.round(number('overtime_hours_90d') ?? 0);
            const pay = number('monthly_salary');

            return `${count(hours, 'hour')} of overtime in the last 3 months${
                pay === null ? '' : `, on ₱${pay.toLocaleString()} a month`
            }`;
        }

        case 'team_mood': {
            const mood = number('team_mood');

            return mood === null
                ? null
                : `Their team rated its mood ${mood.toFixed(1)} out of 5 at the latest check-in`;
        }

        case 'recognition_gap': {
            const months = number('months_since_recognition');

            if (months === null) {
                return null;
            }

            return months < 1
                ? 'Recognised this month'
                : `No award or kudos in ${yearsInWords(Math.round(months) / 12)}`;
        }

        case 'rest': {
            const days = number('leave_days_365d');

            if (days === null) {
                return null;
            }

            return days === 0
                ? 'No leave taken in the last 12 months'
                : `${count(days, 'day')} of leave taken in the last 12 months`;
        }

        default:
            return null;
    }
}
