import { wholeScore } from '@/features/prediction-insights/lib';
import type { Level } from '@/features/prediction-insights/types';
import { BAND_GROUPS } from './constants';
import type { ForecastBand, ForecastRun, ForecastScore } from './types';

/** The bands on the 0–100 scale, Below → Exceeds. */
export function bandLevels(run: ForecastRun): Level<ForecastBand>[] {
    const cuts = run.reference?.bands ?? { below: 60, on_track: 80 };
    const bounds: Record<ForecastBand, [number, number]> = {
        below: [0, cuts.below],
        on_track: [cuts.below, cuts.on_track],
        exceeds: [cuts.on_track, 100],
    };

    return [...BAND_GROUPS].reverse().map(({ key, label, fill }) => ({
        key,
        label,
        fill,
        from: bounds[key][0],
        to: bounds[key][1],
    }));
}

/** The range the next result is likely to land in, when the run gave one. */
export function rangeOf(
    score: ForecastScore,
): { low: number; high: number } | null {
    return score.predicted_low !== null && score.predicted_high !== null
        ? { low: score.predicted_low, high: score.predicted_high }
        : null;
}

/** The expected result as the page writes it: whole, unless that changes its band. */
export function shownRating(score: ForecastScore): string {
    return wholeScore(score.predicted_rating, [60, 80]);
}

/** "75 and 91". */
function rangeWords(range: { low: number; high: number }): string {
    return `${Math.round(range.low)} and ${Math.round(range.high)}`;
}

/** Where the next appraisal is expected to land, in a sentence. */
export function expectedResult(score: ForecastScore): string {
    const range = rangeOf(score);

    return `The most likely result is ${shownRating(score)} out of 100${
        range ? `, and it will probably land between ${rangeWords(range)}` : ''
    }.`;
}

/** Why, in two sentences: the one record it reads, and what usually follows it. */
export function forecastReason(
    score: ForecastScore,
    scoredBy: 'own' | 'general',
): string | null {
    const latest = score.features.rating_latest;

    if (latest === undefined) {
        return null;
    }

    const drift = score.predicted_rating - latest;
    const people =
        scoredBy === 'own'
            ? 'people in your organisation'
            : 'people in past records';
    const next =
        Math.abs(drift) < 1
            ? 'usually got about the same the next time'
            : `usually got about ${Math.abs(drift).toFixed(0)} ${Math.abs(drift) < 1.5 ? 'point' : 'points'} ${drift > 0 ? 'more' : 'less'} the next time`;

    return `Their latest appraisal was ${latest.toFixed(0)}. With a result like that, ${people} ${next}.`;
}

/** The one sentence a person's row in the list carries. */
export function mainReason(score: ForecastScore): string {
    const previous = score.history.at(-1)?.rating;
    const range = rangeOf(score);
    const likely = range ? `, likely between ${rangeWords(range)}` : '';

    if (previous === undefined) {
        return `Expected ${shownRating(score)}${likely}.`;
    }

    return `Last appraisal ${Math.round(previous)}, next expected ${shownRating(score)}${likely}.`;
}
