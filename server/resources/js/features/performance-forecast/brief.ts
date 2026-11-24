import {
    capitalise,
    daysSince,
    outOfTen,
    shortDate,
} from '@/features/prediction-insights/lib';
import { SURFACES } from '@/features/prediction-insights/surfaces';
import type {
    NextStep,
    PredictionContext,
    Verdict,
} from '@/features/prediction-insights/types';
import { personHref } from '@/features/prediction-insights/use-prediction-context';
import { shownRating } from './explain';
import type { ForecastRun, ForecastScore } from './types';

/**
 * The decision brief on one person's performance forecast (ADRs 0099, 0108): where the
 * next appraisal is likely to land, once their readiness, risk of leaving, appraisal
 * sections and earlier forecasts are read beside it, and what to do before the cycle.
 * Plain rules over what is on record — no model call.
 */

const STALE_DAYS = 120;

/** A chance worth naming: an edge the next rating could tip over. */
const EDGE = 0.2;

/** The latest appraisal's weakest section, when it clearly trails the rest. */
function weakestSection(context: PredictionContext | null) {
    const latest = context?.appraisals?.at(-1);

    if (!latest || latest.sections.length < 2) {
        return null;
    }

    const lowest = latest.sections.reduce((a, b) =>
        b.percent < a.percent ? b : a,
    );

    return lowest.percent < latest.percent - 3
        ? { ...lowest, appraisal: latest }
        : null;
}

export function forecastVerdict(
    score: ForecastScore,
    run: ForecastRun,
    context: PredictionContext | null,
): Verdict {
    if (context?.offboarding) {
        return {
            tone: 'closed',
            label: 'Exit in progress',
            headline:
                'They are already leaving, so this appraisal is unlikely to happen.',
            notes: [],
        };
    }

    const chances = score.explanation?.chances ?? null;
    const readiness = context?.signals.promotion;
    const risk = context?.signals.attrition;
    let read: Omit<Verdict, 'notes'>;

    if (score.band === 'below') {
        read = {
            tone: 'urgent',
            label: 'Plan support now',
            headline:
                'Their next appraisal may fall below target. Plan support before the review starts, while there is time to change it.',
        };
    } else if (score.band === 'exceeds') {
        read = {
            tone: 'positive',
            label: 'Expected to exceed',
            headline:
                readiness?.tier === 'high'
                    ? 'They are expected to do very well, and their promotion readiness is High too. Look at both at the next review.'
                    : risk?.tier === 'high'
                      ? 'They are expected to do very well, and they may be thinking of leaving. They are worth keeping.'
                      : 'They are expected to do very well in their next appraisal.',
        };
    } else {
        const up = chances?.exceeds ?? 0;
        const down = chances?.below ?? 0;

        read = {
            tone: down >= EDGE ? 'watch' : 'calm',
            label: 'On track',
            headline:
                up >= EDGE
                    ? 'They are expected to meet the target in their next appraisal, and could go above it.'
                    : down >= EDGE
                      ? 'They are expected to meet the target in their next appraisal, but could fall short of it.'
                      : 'They are expected to meet the target in their next appraisal.',
        };
    }

    const notes: string[] = [];
    const latest = score.features.rating_latest;

    if (latest !== undefined && latest - score.predicted_rating > 3) {
        notes.push(
            'It is expected to be a little lower than last time, which is normal after a high result. It does not mean their work is getting worse.',
        );
    } else if (latest !== undefined && score.predicted_rating - latest > 3) {
        notes.push(
            'It is expected to be a little higher than last time, which is normal after a low result.',
        );
    }

    const age = daysSince(run.created_at);

    if (age > STALE_DAYS) {
        notes.push(
            `This forecast is ${age} days old (${shortDate(run.created_at)}).`,
        );
    }

    return { ...read, notes };
}

export function forecastSteps(
    score: ForecastScore,
    run: ForecastRun,
    context: PredictionContext | null,
    employeeId: number,
): NextStep[] {
    if (context?.offboarding) {
        return [];
    }

    const steps: NextStep[] = [];
    const chances = score.explanation?.chances ?? null;
    const period = run.target_period?.name ?? 'the next review';
    const weakest = weakestSection(context);
    const training =
        context?.training !== null && context?.training !== undefined
            ? { href: '/training', label: 'Find training' }
            : undefined;

    if (score.band === 'below') {
        steps.push({
            key: 'goals',
            title: `Agree on clear goals for ${period}`,
            because: `They are expected to get ${shownRating(score)}, and the target starts at 60.`,
        });
    }

    if (weakest && score.band !== 'exceeds') {
        steps.push({
            key: 'develop',
            title: `Help them improve in “${weakest.name}”`,
            because: `It was their lowest part of the latest appraisal: ${Math.round(weakest.percent)}%, against ${Math.round(weakest.appraisal.percent)}% overall.`,
            link: training,
        });
    }

    if (score.band === 'below' || (chances?.below ?? 0) >= EDGE) {
        steps.push({
            key: 'checkin',
            title: 'Check in with them halfway through',
            because:
                'Halfway is early enough to see whether the support is working before the result is set.',
        });
    }

    if (score.band === 'exceeds' || (chances?.exceeds ?? 0) >= EDGE) {
        steps.push({
            key: 'stretch',
            title: 'Offer them a bigger goal or more responsibility',
            because: `${capitalise(outOfTen(score.band === 'exceeds' ? score.confidence : chances!.exceeds))} people with a result like theirs go above target next time.`,
        });
    }

    const readiness = context?.signals.promotion;

    if (readiness && readiness.tier !== 'low' && score.band === 'exceeds') {
        steps.push({
            key: 'readiness',
            title: 'Look at their promotion readiness',
            because: `It is ${SURFACES.promotion.labels[readiness.tier] ?? readiness.tier}.`,
            link: {
                href: personHref('promotion', employeeId),
                label: 'See their promotion readiness',
            },
        });
    }

    const risk = context?.signals.attrition;

    if (risk && risk.tier !== 'low') {
        steps.push({
            key: 'risk',
            title: 'Keep in mind that they could leave',
            because: `Their attrition risk is ${SURFACES.attrition.labels[risk.tier] ?? risk.tier}.`,
            link: {
                href: personHref('attrition', employeeId),
                label: 'See their attrition risk',
            },
        });
    }

    return steps.slice(0, 4);
}

/** An earlier forecast for them, and what the appraisal actually gave. */
export type CheckedForecast = {
    period: string;
    expected: number;
    range: { low: number; high: number };
    actual: number;
    inRange: boolean;
};

/** The earlier forecasts for this person that an appraisal has since tested. */
export function checkedForecasts(
    context: PredictionContext,
): CheckedForecast[] {
    return context.history.flatMap((h) =>
        h.actual != null && h.low != null && h.high != null
            ? [
                  {
                      period: h.period ?? shortDate(h.at),
                      expected: h.score,
                      range: { low: h.low, high: h.high },
                      actual: h.actual,
                      inRange: h.actual >= h.low && h.actual <= h.high,
                  },
              ]
            : [],
    );
}
