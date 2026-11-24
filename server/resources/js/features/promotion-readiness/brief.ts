import {
    capitalise,
    chanceOfReaching,
    chanceWords,
    daysSince,
    levelChange,
    outOfTen,
} from '@/features/prediction-insights/lib';
import { SURFACES } from '@/features/prediction-insights/surfaces';
import type {
    NextStep,
    PredictionContext,
    Signal,
    Verdict,
} from '@/features/prediction-insights/types';
import { personHref } from '@/features/prediction-insights/use-prediction-context';
import { REFERENCE_PROMOTION_RATE, TIER_LABELS } from './constants';
import { tierOfScore } from './explain';
import type { ReadinessRun, ReadinessScore, ReadinessTier } from './types';

/**
 * The decision brief on one person's promotion readiness (ADRs 0099, 0108): what it
 * means for a promotion decision once their risk of leaving, their forecast and their
 * appraisals are read beside it, and what to do next. Plain rules over what is on
 * record — no model call.
 */

const STALE_DAYS = 60;

/** The usual promotion rate for this run: the organisation's own when its model scored. */
export function averageRate(run: ReadinessRun): number {
    return run.scored_by === 'own' && run.base_rate !== null
        ? run.base_rate
        : REFERENCE_PROMOTION_RATE;
}

/** How often people with a record like theirs were promoted, against the usual rate. */
export function promotedLikeThem(
    score: ReadinessScore,
    run: ReadinessRun,
): string {
    const own = run.scored_by === 'own' && run.base_rate !== null;
    const usual = outOfTen(averageRate(run));
    const theirs = outOfTen(score.probability);

    return `${theirs} people with appraisals like theirs were promoted ${
        own ? 'here before their next appraisal' : 'within a year'
    }${theirs === usual ? ', which is about what is usual.' : `. The usual is ${usual}.`}`;
}

/**
 * The chance their next appraisal reaches `target`, from the performance
 * forecast's range — or null when there is no forecast with a range.
 */
export function forecastChance(
    forecast: Signal | null | undefined,
    target: number | null,
): number | null {
    if (
        !forecast ||
        target === null ||
        forecast.low == null ||
        forecast.high == null
    ) {
        return null;
    }

    return chanceOfReaching(
        forecast.score,
        forecast.low,
        forecast.high,
        target,
    );
}

/**
 * A threshold as a goal people can be given: the whole percentage that reaches it.
 * Rounded up, so a goal that is met always moves the person.
 */
function wholeGoal(from: number | null): number | null {
    return from === null ? null : Math.ceil(from);
}

/** The next tier up and the next appraisal (a whole percentage) it takes, if any. */
export function nextTarget(
    score: ReadinessScore,
): { tier: 'medium' | 'high'; from: number } | null {
    const outlook = score.explanation?.outlook;

    if (!outlook || score.tier === 'high') {
        return null;
    }

    const medium = wholeGoal(outlook.medium_from);
    const high = wholeGoal(outlook.high_from);

    // A result that reaches Medium may reach High at once: then High is the goal.
    if (high !== null && (score.tier === 'medium' || medium === high)) {
        return { tier: 'high', from: high };
    }

    return score.tier === 'medium' || medium === null
        ? null
        : { tier: 'medium', from: medium };
}

/** What each next result would make them, best first, in whole percentages. */
export function nextResults(
    score: ReadinessScore,
    run: ReadinessRun,
): { when: string; tier: ReadinessTier }[] {
    const outlook = score.explanation?.outlook;

    if (!outlook) {
        return [];
    }

    const high = wholeGoal(outlook.high_from);
    const medium = wholeGoal(outlook.medium_from);
    const rows: { when: string; tier: ReadinessTier }[] = [];

    if (high !== null) {
        rows.push({ when: `${high}% or higher`, tier: 'high' });
    }

    if (medium !== null && (high === null || medium < high)) {
        rows.push({
            when:
                high === null
                    ? `${medium}% or higher`
                    : high - 1 === medium
                      ? `${medium}%`
                      : `${medium}% to ${high - 1}%`,
            tier: 'medium',
        });
    }

    const lowest = medium ?? high;

    if (lowest !== null && lowest > 0) {
        rows.push({ when: `Below ${lowest}%`, tier: 'low' });
    }

    const tier =
        outlook.same_again === null
            ? null
            : tierOfScore(run, outlook.same_again);

    if (tier !== null && score.features.rating_latest !== undefined) {
        rows.push({
            when: `The same again (${score.features.rating_latest.toFixed(0)}%)`,
            tier,
        });
    }

    return rows;
}

/** Whether the same result again would put them in a lower group than now. */
export function slipsBack(score: ReadinessScore, run: ReadinessRun): boolean {
    const same = score.explanation?.outlook?.same_again ?? null;
    const tier = same === null ? null : tierOfScore(run, same);
    const order: ReadinessTier[] = ['low', 'medium', 'high'];

    return tier !== null && order.indexOf(tier) < order.indexOf(score.tier);
}

export function promotionVerdict(
    score: ReadinessScore,
    run: ReadinessRun,
    context: PredictionContext | null,
): Verdict {
    if (context?.offboarding) {
        return {
            tone: 'closed',
            label: 'Exit in progress',
            headline:
                'They are already leaving, so there is no promotion to decide now.',
            notes: [],
        };
    }

    const risk = context?.signals.attrition;
    const target = nextTarget(score);
    const chance = forecastChance(
        context?.signals.performance,
        target?.from ?? null,
    );
    const notes: string[] = [];
    let read: Omit<Verdict, 'notes'>;

    if (score.tier === 'high') {
        read = {
            tone: 'positive',
            label: 'Ready to put forward',
            headline:
                risk?.tier === 'high'
                    ? 'Their appraisals support a promotion, and they may be thinking of leaving. Decide soon.'
                    : risk?.tier === 'medium'
                      ? 'Their appraisals support a promotion. Talk with them about their path soon, as there are some signs they could leave.'
                      : 'Their appraisals support a promotion. Consider them at the next promotion review.',
        };
    } else if (score.tier === 'medium') {
        read = {
            tone: 'watch',
            label: 'Developing',
            headline: target
                ? `They are getting there. A next appraisal of ${target.from}% or higher would make them ready.`
                : 'They are getting there, but it will take more than one strong appraisal.',
        };
    } else {
        read = {
            tone: 'calm',
            label: 'Not yet',
            headline: target
                ? `Their appraisals do not point to a promotion yet. A next appraisal of ${target.from}% or higher would move them up to ${TIER_LABELS[target.tier]}.`
                : 'Their appraisals do not point to a promotion yet, and it will take more than one strong appraisal.',
        };
    }

    const changed = context
        ? levelChange(context.history, score.tier, TIER_LABELS)
        : null;

    if (changed) {
        notes.push(changed);
    }

    if (chance !== null) {
        const words = chanceWords(chance);

        notes.push(
            words.startsWith('about')
                ? `Going by their performance forecast, the chance of reaching that is ${words}.`
                : `Going by their performance forecast, they are ${words} to reach that.`,
        );
    }

    if (score.basis === 'latest_appraisal') {
        notes.push(
            'Be careful with this one: it rests on a single appraisal, so the system cannot see whether their work is improving.',
        );
    }

    const age = daysSince(run.created_at);

    if (age > STALE_DAYS) {
        notes.push(
            `This result is ${age} days old. Run a new assessment once the latest appraisals are done.`,
        );
    }

    return { ...read, notes };
}

export function promotionSteps(
    score: ReadinessScore,
    run: ReadinessRun,
    context: PredictionContext | null,
    employeeId: number,
): NextStep[] {
    if (context?.offboarding) {
        return [];
    }

    const steps: NextStep[] = [];
    const risk = context?.signals.attrition;
    const riskStep = (title: string): NextStep | null =>
        risk && risk.tier !== 'low'
            ? {
                  key: 'risk',
                  title,
                  because: `Their attrition risk is ${SURFACES.attrition.labels[risk.tier] ?? risk.tier}.`,
                  link: {
                      href: personHref('attrition', employeeId),
                      label: 'See their attrition risk',
                  },
              }
            : null;

    if (score.tier === 'high') {
        steps.push({
            key: 'review',
            title: 'Put them forward at the next promotion review',
            because: capitalise(promotedLikeThem(score, run)),
        });

        const quick = riskStep('Do not wait too long');

        if (quick) {
            steps.push(quick);
        }

        steps.push({
            key: 'role',
            title: 'Agree on what the next role would be',
            because:
                'The system only reads appraisals. It cannot see whether a role is open, or what they want next.',
        });

        return steps;
    }

    const target = nextTarget(score);

    if (target) {
        steps.push({
            key: 'goal',
            title: `Set a goal for the next appraisal: ${target.from}% or higher`,
            because: `That is what it takes to reach ${TIER_LABELS[target.tier]}.`,
        });
    }

    const latest = context?.appraisals?.at(-1);
    const lowest =
        latest && latest.sections.length > 1
            ? latest.sections.reduce((a, b) => (b.percent < a.percent ? b : a))
            : null;

    if (latest && lowest && lowest.percent < latest.percent - 3) {
        steps.push({
            key: 'develop',
            title: `Help them improve in “${lowest.name}”`,
            because: `It was their lowest part of the latest appraisal: ${Math.round(lowest.percent)}%, against ${Math.round(latest.percent)}% overall.`,
            link:
                context?.training !== null
                    ? { href: '/training', label: 'Find training' }
                    : undefined,
        });
    }

    const change = score.features.rating_change;

    if (change !== undefined && change < -2) {
        steps.push({
            key: 'drop',
            title: 'Ask what changed since the appraisal before',
            because: `Their result went down by ${Math.abs(change).toFixed(1)} points.`,
        });
    }

    if (score.basis === 'latest_appraisal') {
        steps.push({
            key: 'revisit',
            title: 'Look again after their next appraisal',
            because:
                'With two appraisals the system can see whether their work is improving, which matters most.',
        });
    }

    const mind = riskStep('Keep in mind that they could leave');

    if (mind) {
        steps.push(mind);
    }

    return steps.slice(0, 4);
}
