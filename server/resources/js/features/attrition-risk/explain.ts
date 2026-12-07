import {
    capitalise,
    comparedShares,
    count,
    wholeScore,
    yearsInWords,
} from '@/features/prediction-insights/lib';
import type {
    Level,
    PlainReason,
    PointsRow,
} from '@/features/prediction-insights/types';
import { INPUT_FIELDS, PULSE_INPUTS, RISK_GROUPS } from './constants';
import { notableSigns } from './signs';
import type { RiskFactor, RiskRun, RiskScore, RiskTier } from './types';

const FIELDS = Object.fromEntries(INPUT_FIELDS.map((f) => [f.key, f]));

/** Withdrawal's levels, least to most (synapse_ml.attrition.indicators). */
const WITHDRAWAL_LEVELS = ['None', 'Low', 'Moderate', 'High'];

/** A level of withdrawal as an amount of absence and lateness. */
const WITHDRAWAL_AMOUNTS: Record<string, string> = {
    None: 'none',
    Low: 'a few',
    Moderate: 'some',
    High: 'many',
};

/** Fewer people than this behind a rate, and it is not quoted as evidence. */
const FEW = 10;

/** The points from which an effect is called big, and medium. */
const BIG = 12;
const MEDIUM = 5;

/**
 * The tiers on the 0–100 scale: the run's own cuts (38 / 62 since ADR 0115), or 33 /
 * 66 for a run from before runs carried them.
 */
export function riskLevels(run: RiskRun): Level<RiskTier>[] {
    const tiers = run.reference?.tiers ?? { medium_from: 33, high_from: 66 };
    const bounds: Record<RiskTier, [number, number]> = {
        low: [0, tiers.medium_from],
        medium: [tiers.medium_from, tiers.high_from],
        high: [tiers.high_from, 100],
    };

    return [...RISK_GROUPS].reverse().map(({ key, label, fill }) => ({
        key,
        label,
        fill,
        from: bounds[key][0],
        to: bounds[key][1],
    }));
}

/** The score as the page writes it: whole, unless that would change its tier. */
export function shownScore(score: RiskScore, run: RiskRun): string {
    return wholeScore(
        score.score,
        riskLevels(run).map((level) => level.from),
    );
}

/** An input's label as the page names it ("Time since last promotion"). */
export function inputLabel(
    factor: Pick<RiskFactor, 'feature' | 'label'>,
): string {
    return factor.feature === 'withdrawal'
        ? 'Absences and late arrivals'
        : (FIELDS[factor.feature]?.label ?? factor.label);
}

/** A recorded value as the page shows it ("8 months", "₱22,076", "Never"). */
export function formatInput(feature: string, value: number | string): string {
    return FIELDS[feature]?.format(value) ?? String(value);
}

function lowerFirst(text: string): string {
    return text.charAt(0).toLowerCase() + text.slice(1);
}

/** The risk points a factor adds (+) or takes away (−). */
export function factorPoints(factor: RiskFactor): number {
    return factor.impact * 100;
}

/** "absent 2 days and late 6 times", "not absent or late at all". */
export function attendancePhrase(
    components: Record<string, number | string> | null | undefined,
): string | null {
    const absences = components?.absences_90d;
    const lates = components?.lates_90d;

    if (absences === undefined && lates === undefined) {
        return null;
    }

    const days = Math.round(Number(absences ?? 0));
    const times = Math.round(Number(lates ?? 0));

    if (days === 0 && times === 0) {
        return 'not absent or late at all';
    }

    if (days === 0) {
        return `never absent, but late ${count(times, 'time')}`;
    }

    return times === 0
        ? `absent ${count(days, 'day')}, but never late`
        : `absent ${count(days, 'day')} and late ${count(times, 'time')}`;
}

/**
 * Whether this score was read by a model that asks the quarterly questions (ADR
 * 0115): it holds an answer or the training count, or its readings say their kind.
 * Scores from before them read employment type, pay and attendance instead.
 */
export function readsQuarterly(score: RiskScore): boolean {
    if (
        'trainings_3y' in score.features ||
        PULSE_INPUTS.some((key) => key in score.features)
    ) {
        return true;
    }

    if ('employment_type' in score.features) {
        return false;
    }

    return (score.explanation?.indicators ?? []).some(
        (reading) => reading.kind !== undefined,
    );
}

/** How many quarterly answers the score had (none: not answered in six months). */
export function quarterlyAnswered(score: RiskScore): number {
    return PULSE_INPUTS.filter(
        (key) =>
            score.features[key] !== undefined && score.features[key] !== null,
    ).length;
}

/** Whether the record says this person was never promoted here. */
export function neverPromoted(
    features: Record<string, number | string>,
): boolean {
    return (
        features.ever_promoted !== undefined &&
        Number(features.ever_promoted) === 0
    );
}

/**
 * What on the record a reason is, as a sentence about the person. Someone never
 * promoted has their whole tenure counted as the wait (the survey's own
 * substitution), so that wait is worded as time here without a promotion.
 */
export function reasonText(
    factor: RiskFactor,
    features: Record<string, number | string> = {},
): string {
    const value = factor.value;

    if (value === undefined) {
        return inputLabel(factor);
    }

    const n = Number(value);

    switch (factor.feature) {
        case 'tenure_years':
            return `They have been with the company for ${n < 1 ? 'only ' : ''}${yearsInWords(value)}`;
        case 'trainings_3y':
            return n === 0
                ? 'They have had no training programmes in the last 3 years'
                : `They have completed ${count(Math.round(n), 'training programme')} in the last 3 years`;
        // Their own quarterly answers (ADR 0115), said as theirs.
        case 'job_security':
            return Math.round(n) >= 1
                ? 'They say their job feels secure'
                : 'They say their job does not feel secure';
        case 'work_life_balance':
            return [
                'They find it difficult to balance work and life',
                'They find balancing work and life only somewhat easy',
                'They find it easy to balance work and life',
            ][Math.round(n)];
        case 'exhaustion':
            return [
                'They say they are not mentally or emotionally exhausted',
                'They say they are sometimes mentally or emotionally exhausted',
                'They say they are mentally or emotionally exhausted',
            ][Math.round(n)];
        case 'physical_stress':
            return [
                'They say the work does not strain them physically',
                'They say the work sometimes strains them physically',
                'They say the work strains them physically',
            ][Math.round(n)];
        case 'commitment':
            return `They say their commitment to the company is ${['low', 'moderate', 'strong'][Math.round(n)]}`;
        case 'deserved_promotion':
            return Math.round(n) >= 1
                ? 'They feel they are getting the promotion they deserve'
                : 'They feel they are not getting the promotion they deserve';
        case 'environment_satisfaction':
            return `They are ${['dissatisfied', 'somewhat satisfied', 'satisfied'][Math.round(n)]} with the work environment`;
        case 'training_useful':
            return Math.round(n) >= 1
                ? 'They say the training here has helped them'
                : 'They say the training here has not helped them';
        case 'years_since_promotion':
            if (!neverPromoted(features)) {
                return `They were last promoted ${yearsInWords(value)} ago`;
            }

            return n < 1
                ? 'They are new here, so they have not been promoted yet'
                : `They have been here ${yearsInWords(value)} without a promotion`;
        case 'ever_promoted':
            return n > 0
                ? 'They have been promoted here before'
                : 'They have never been promoted here';
        case 'monthly_salary':
            return `Their pay is ${formatInput('monthly_salary', value)} a month`;
        case 'employment_type':
            return (
                {
                    regular: 'They are a regular employee',
                    probationary: 'They are still on probation',
                    part_time: 'They work part-time',
                    contractual: 'They are on a contract',
                }[String(value)] ?? `Employment type: ${value}`
            );
        case 'withdrawal':
            return `They were ${attendancePhrase(factor.components) ?? `${WITHDRAWAL_AMOUNTS[String(value)] ?? value} absent or late`} in the last 3 months`;
        case 'absences_90d':
            return n === 0
                ? 'They were never absent in the last 3 months'
                : `They were absent ${formatInput('absences_90d', value)} in the last 3 months`;
        case 'lates_90d':
            return n === 0
                ? 'They were never late in the last 3 months'
                : `They were late ${formatInput('lates_90d', value)} in the last 3 months`;
        case 'team_mood':
            return `Their team’s mood is ${n.toFixed(1)} out of 5`;
        case 'team_engagement':
            return `Their team’s energy for work is ${n.toFixed(1)} out of 6`;
        case 'team_leave_thoughts':
            return `${Math.round(n * 100)}% of their team often think of leaving`;
        case 'months_since_recognition':
            return n < 1
                ? 'They were recognised this month'
                : `They were last recognised ${yearsInWords(n / 12)} ago, or never`;
        case 'leave_days_365d':
            return n === 0
                ? 'They took no leave in the last 12 months'
                : `They took ${count(n, 'day')} of leave in the last 12 months`;
        default:
            return inputLabel(factor);
    }
}

/**
 * Why a reason should not be acted on by itself, when that is so. The system reads
 * facts together, so one of them can count in a direction that looks wrong on its own
 * ("never absent" raising risk). Saying so is honest, and it is what keeps a reader
 * from treating good attendance as a problem.
 */
export function cautionFor(factor: RiskFactor): string | undefined {
    const rest =
        'The system counted it together with the rest of their record, so do not act on it alone.';

    if (factor.feature === 'withdrawal') {
        const own = WITHDRAWAL_LEVELS.indexOf(String(factor.value));
        const usual = WITHDRAWAL_LEVELS.indexOf(String(factor.typical));

        if (factor.impact > 0 && own === 0) {
            return `This looks odd, because good attendance is a good thing. ${rest}`;
        }

        if (factor.impact < 0 && own > usual) {
            return `This looks odd, because being absent or late is not a good sign. ${rest}`;
        }

        if (own === usual) {
            return `This is about what is usual. ${rest}`;
        }
    }

    if (factor.evidence?.consistent === false) {
        return `This looks odd, because by itself it points the other way. ${rest}`;
    }

    return factor.evidence?.consistent === null
        ? `By itself this makes little difference. ${rest}`
        : undefined;
}

/**
 * Whether a reason would surprise a reader who sees only it: good news that raises
 * the risk (a promotion, regular employment). The data backs it and the breakdown
 * shows the figures, but one line in a list is not the place to meet it.
 */
function surprising(factor: RiskFactor): boolean {
    const below =
        factor.value !== undefined &&
        factor.typical !== undefined &&
        Number(factor.value) < Number(factor.typical);

    switch (factor.feature) {
        case 'ever_promoted':
            return Number(factor.value) > 0;
        case 'years_since_promotion':
            return below;
        case 'employment_type':
            return factor.value === 'regular';
        case 'monthly_salary':
            return !below;
        default:
            return false;
    }
}

/** How often people with the same record left, when the data backs the reason. */
export function evidenceFor(
    factor: RiskFactor,
    run: Pick<RiskRun, 'reference'>,
): string | undefined {
    const e = factor.evidence;

    if (
        !e ||
        e.consistent !== true ||
        e.people < FEW ||
        e.typical_rate === null
    ) {
        return undefined;
    }

    const [own, usual] = comparedShares(e.rate, e.typical_rate);
    const where =
        run.reference?.evidence?.source === 'own_records'
            ? 'In your own records'
            : 'In the survey behind these results';

    return `${where}, ${own} like this left, against ${usual} with the usual record.`;
}

/** Whether a run kept its reasons at all (the oldest ones kept only the score). */
export function hasReasons(score: RiskScore): boolean {
    return score.explanation !== null || score.factors.length > 0;
}

/** The reasons as sentences, strongest first (a push up is bad news here). */
export function plainReasons(
    score: RiskScore,
    run: Pick<RiskRun, 'reference'>,
): PlainReason[] {
    return score.factors.map((factor) => {
        const points = Math.abs(factorPoints(factor));
        const caution = cautionFor(factor);

        return {
            key: factor.feature,
            text: `${reasonText(factor, score.features)}.`,
            effect: factor.impact > 0 ? 'raises' : 'lowers',
            favourable: factor.impact < 0,
            strength: points >= BIG ? 3 : points >= MEDIUM ? 2 : 1,
            evidence: caution ? undefined : evidenceFor(factor, run),
            caution,
        };
    });
}

/** The reasons that raise the risk and make sense to act on, strongest first. */
export function actionableReasons(score: RiskScore): RiskFactor[] {
    return score.factors.filter(
        (f) => f.impact > 0 && cautionFor(f) === undefined,
    );
}

/** The reasons as rows of the "How we got this" table. */
export function pointsRows(score: RiskScore): PointsRow[] {
    return score.factors.map((factor) => {
        const indicator = factor.feature === 'withdrawal';
        const e = factor.evidence;

        return {
            key: factor.feature,
            label: inputLabel(factor),
            value: indicator
                ? capitalise(
                      attendancePhrase(factor.components) ??
                          String(factor.value ?? '—'),
                  )
                : factor.value === undefined
                  ? '—'
                  : formatInput(factor.feature, factor.value),
            usual: indicator
                ? (WITHDRAWAL_AMOUNTS[String(factor.typical)] ?? null)
                : ['employment_type', 'ever_promoted'].includes(factor.feature)
                  ? factor.typical === undefined
                      ? null
                      : formatInput(factor.feature, factor.typical)
                  : (factor.typical_band ?? null),
            points: factorPoints(factor),
            favourable: factor.impact < 0,
            note: e
                ? `${Math.round(e.rate * 100)}% of the ${e.people} people like this left${e.typical_rate === null ? '' : `, against ${Math.round(e.typical_rate * 100)}% with the usual record`}.`
                : null,
        };
    });
}

/**
 * The one sentence a person's row in the list carries: the strongest reason that makes
 * sense by itself, else the clearest sign on their record. Someone settled needs none.
 * Pay is named but never its amount, which belongs to the breakdown.
 */
export function mainReason(score: RiskScore): string {
    if (score.tier === 'low' || !hasReasons(score)) {
        return '';
    }

    const top = actionableReasons(score).find((f) => !surprising(f));

    if (top) {
        return top.feature === 'monthly_salary'
            ? 'Their pay is on the low side.'
            : `${reasonText(top, score.features)}.`;
    }

    const sign = notableSigns(score)[0];

    // A sign is not part of the score, so it is never worded as the reason for it.
    return sign
        ? `Worth asking about: ${lowerFirst(sign.detail)}.`
        : 'No single thing stands out. Ask how they are doing.';
}
