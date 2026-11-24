import {
    capitalise,
    count,
    yearsInWords,
} from '@/features/prediction-insights/lib';
import type { RiskIndicatorReading, RiskScore } from './types';

/**
 * The behavioural indicators (ADR 0101, 0102) as a reader would name them: each is a
 * feeling that work records can hint at. They are signs, not measurements — no one's
 * own check-in answer is ever read, only their team's shown result.
 */
const SIGN_LABELS: Record<string, string> = {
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
                          strength: Math.min(
                              SIGN_STRENGTHS.length - 1,
                              reading.rank,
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

    switch (reading.key) {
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
