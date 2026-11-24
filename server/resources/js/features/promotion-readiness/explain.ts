import { capitalise, wholeScore } from '@/features/prediction-insights/lib';
import type {
    Level,
    PlainReason,
    PointsRow,
} from '@/features/prediction-insights/types';
import { formatChange, READINESS_GROUPS, TIER_LABELS } from './constants';
import type {
    ReadinessFactor,
    ReadinessRun,
    ReadinessScore,
    ReadinessTier,
} from './types';

/** The points from which an effect is called big, and medium. */
const BIG = 15;
const MEDIUM = 5;

/** Where the tiers begin when a run does not say (from before explanations). */
const THIRDS = { medium: 100 / 3, high: 200 / 3 };

/** The tiers on the score scale, Low → High. */
export function readinessLevels(run: ReadinessRun): Level<ReadinessTier>[] {
    const cuts = run.reference?.tier_scores ?? THIRDS;
    const bounds: Record<ReadinessTier, [number, number]> = {
        low: [0, cuts.medium],
        medium: [cuts.medium, cuts.high],
        high: [cuts.high, 100],
    };

    return [...READINESS_GROUPS].reverse().map(({ key, fill }) => ({
        key,
        label: TIER_LABELS[key],
        fill,
        from: bounds[key][0],
        to: bounds[key][1],
    }));
}

/**
 * Where to stand someone on the scale: their score, or the middle of their tier on a
 * run that does not say where the tiers begin.
 */
export function placeOnScale(score: ReadinessScore, run: ReadinessRun): number {
    if (run.reference) {
        return score.score;
    }

    const level = readinessLevels(run).find((l) => l.key === score.tier)!;

    return (level.from + level.to) / 2;
}

/** The score as the page writes it: whole, unless that would change its tier. */
export function shownScore(score: ReadinessScore, run: ReadinessRun): string {
    return wholeScore(
        score.score,
        run.reference ? Object.values(run.reference.tier_scores) : [],
    );
}

/** The tier a score on the run's scale falls in (for the next appraisal). */
export function tierOfScore(
    run: ReadinessRun,
    score: number,
): ReadinessTier | null {
    if (!run.reference) {
        return null;
    }

    if (score >= run.reference.tier_scores.high) {
        return 'high';
    }

    return score >= run.reference.tier_scores.medium ? 'medium' : 'low';
}

/** "Their appraisal went up by 11.6 points since the one before." */
function changeText(change: number): string {
    const points = `${Math.abs(change).toFixed(1)} points`;

    if (Math.abs(change) < 0.05) {
        return 'Their appraisal stayed the same as the one before';
    }

    return change > 0
        ? `Their appraisal went up by ${points} since the one before`
        : `Their appraisal went down by ${points} since the one before`;
}

/** What on the record a reason is, as a sentence about the person. */
export function reasonText(factor: ReadinessFactor): string {
    if (factor.value === undefined) {
        return factor.label;
    }

    return factor.feature === 'rating_change'
        ? changeText(factor.value)
        : `Their latest appraisal was ${factor.value.toFixed(0)}%`;
}

function usualText(factor: ReadinessFactor): string | undefined {
    if (factor.typical === undefined) {
        return undefined;
    }

    if (factor.feature === 'rating_latest') {
        return `The usual is ${factor.typical.toFixed(0)}%.`;
    }

    const move = factor.typical.toFixed(1).replace(/\.0$/, '');

    return `Most go ${factor.typical >= 0 ? 'up' : 'down'} by about ${move.replace('-', '')} points. Improving from one appraisal to the next matters most.`;
}

/** The reasons as sentences, strongest first (a push up is good news here). */
export function plainReasons(score: ReadinessScore): PlainReason[] {
    return score.factors.map((factor) => {
        const points = Math.abs(factor.impact);

        return {
            key: factor.feature,
            text: `${reasonText(factor)}.`,
            effect: factor.impact >= 0 ? 'raises' : 'lowers',
            favourable: factor.impact >= 0,
            strength: points >= BIG ? 3 : points >= MEDIUM ? 2 : 1,
            evidence: usualText(factor),
        };
    });
}

/** The reasons as rows of the "How we got this" table. */
export function pointsRows(score: ReadinessScore): PointsRow[] {
    const shown = (factor: ReadinessFactor, value: number | undefined) =>
        value === undefined
            ? null
            : factor.feature === 'rating_change'
              ? formatChange(value)
              : `${value.toFixed(1)}%`;

    return score.factors.map((factor) => ({
        key: factor.feature,
        label: factor.label,
        value: shown(factor, factor.value) ?? '—',
        usual: shown(factor, factor.typical),
        points: factor.impact,
        favourable: factor.impact >= 0,
    }));
}

/** The one sentence a person's row in the list carries: their appraisals, in words. */
export function mainReason(score: ReadinessScore): string {
    const { rating_latest: latest, rating_change: change } = score.features;

    if (latest === undefined) {
        return 'No appraisal on record.';
    }

    if (change === undefined) {
        return `Latest appraisal ${latest.toFixed(0)}%. It is their only one so far.`;
    }

    const moved =
        Math.abs(change) < 0.5
            ? 'about the same as the one before'
            : `${change > 0 ? 'up' : 'down'} ${Math.abs(change).toFixed(0)} from the one before`;

    return capitalise(`latest appraisal ${latest.toFixed(0)}%, ${moved}.`);
}
