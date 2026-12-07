import {
    count,
    daysSince,
    levelChange,
} from '@/features/prediction-insights/lib';
import { SURFACES } from '@/features/prediction-insights/surfaces';
import type {
    NextStep,
    PredictionContext,
    Verdict,
} from '@/features/prediction-insights/types';
import { personHref } from '@/features/prediction-insights/use-prediction-context';
import { TIER_LABELS, inputsRead } from './constants';
import {
    actionableReasons,
    evidenceFor,
    formatInput,
    neverPromoted,
    quarterlyAnswered,
    readsQuarterly,
    reasonText,
} from './explain';
import { notableSigns } from './signs';
import type {
    RiskFactor,
    RiskRun,
    RiskScenario,
    RiskScore,
    RiskTier,
} from './types';

/**
 * The decision brief on one person's attrition risk (ADRs 0099, 0108): how urgent it
 * is once their other results and record are read beside it, what to do next and why,
 * and what could help. Plain rules over what is on record — no model call, and nothing
 * said that the record does not show.
 */

/** A run older than this is flagged as possibly out of date. */
const STALE_DAYS = 60;

/** A change of fewer points than this is called no real difference. */
const REAL_CHANGE = 5;

const EXIT_NOUNS: Record<string, string> = {
    resignation: 'A resignation',
    termination: 'A termination',
    retirement: 'A retirement',
    end_of_contract: 'An end of contract',
};

/** How strong a performer the other screens say this person is. */
function strength(
    context: PredictionContext | null,
): 'strong' | 'weak' | 'unknown' {
    const forecast = context?.signals.performance;
    const readiness = context?.signals.promotion;

    if (forecast?.tier === 'exceeds' || readiness?.tier === 'high') {
        return 'strong';
    }

    return forecast?.tier === 'below' ? 'weak' : 'unknown';
}

export function attritionVerdict(
    score: RiskScore,
    run: RiskRun,
    context: PredictionContext | null,
): Verdict {
    if (context?.offboarding) {
        return {
            tone: 'closed',
            label: 'Exit in progress',
            headline: `${EXIT_NOUNS[context.offboarding.type] ?? 'An exit'} is already in progress, so this result no longer matters. The exit interview is where to learn why.`,
            notes: [],
        };
    }

    const value = strength(context);
    const read: Record<RiskTier, Omit<Verdict, 'notes'>> = {
        high: {
            tone: 'urgent',
            label: 'Act now',
            headline:
                value === 'strong'
                    ? 'They may be thinking of leaving, and they are one of your stronger performers. Talk with them this week.'
                    : value === 'weak'
                      ? 'They may be thinking of leaving, and their work may be slipping too. Talk with them this week about both.'
                      : 'They may be thinking of leaving. Talk with them this week.',
        },
        medium: {
            tone: 'watch',
            label: 'Check in soon',
            headline:
                value === 'strong'
                    ? 'They are one of your stronger performers, and there are some signs they could leave. Check in with them in the next few weeks.'
                    : 'There are some signs they could leave. Check in with them in the next few weeks.',
        },
        low: {
            tone: 'calm',
            label: 'No action needed',
            headline:
                value === 'strong'
                    ? 'They look settled, and they are one of your stronger performers. Keep recognising their work.'
                    : 'They look settled. There is nothing urgent here.',
        },
    };

    const notes: string[] = [];
    const changed = context
        ? levelChange(context.history, score.tier, TIER_LABELS)
        : null;

    if (changed) {
        notes.push(changed);
    }

    // Not answered: the score rests on time here and training alone, which by
    // design never reads Stable or High (ADR 0115). Said first, because it is the
    // reason the result is what it is.
    const unanswered = readsQuarterly(score) && quarterlyAnswered(score) === 0;

    if (unanswered) {
        notes.push(
            'They have not answered the quarterly questions in the last six months, so this rests on their time here and their training alone, and reads At watch until they do. The questions are optional; a conversation tells you more.',
        );
    } else if (score.confidence < 0.75) {
        const inputs = inputsRead(run, score.features).length;

        notes.push(
            `Be careful with this one: only ${Math.round(score.confidence * inputs)} of the ${inputs} things the system looks at are on their record${readsQuarterly(score) ? ', counting the quarterly questions they skipped' : ''}.`,
        );
    }

    const age = daysSince(run.created_at);

    if (age > STALE_DAYS) {
        notes.push(
            `This result is ${age} days old. Run a new assessment to bring it up to date.`,
        );
    }

    return { ...read[score.tier], notes };
}

/** What to ask about, and what to do, for each reason worth acting on. */
function stepFor(
    factor: RiskFactor,
    score: RiskScore,
    run: RiskRun,
    context: PredictionContext | null,
    employeeId: number,
): { step: NextStep; prompt: string } | null {
    const { value, typical } = factor;
    const below =
        value !== undefined &&
        typical !== undefined &&
        Number(value) < Number(typical);
    const evidence = evidenceFor(factor, run);
    const because = `${reasonText(factor, score.features)}.${evidence ? ` ${evidence}` : ''}`;

    switch (factor.feature) {
        case 'years_since_promotion':
        case 'ever_promoted': {
            const never = neverPromoted(score.features);
            const wait = Number(score.features.years_since_promotion ?? 0);

            // Never promoted and new: the wait is just their tenure so far.
            if (never && wait < 1) {
                return {
                    step: {
                        key: 'settling',
                        title: 'Ask how they are settling in',
                        because,
                    },
                    prompt: 'Is the job what you expected when you joined?',
                };
            }

            // Promoted, and more recently than usual: the new role is the question.
            if (!never && factor.feature === 'years_since_promotion' && below) {
                return {
                    step: {
                        key: 'new-role',
                        title: 'Ask how the role has been since their promotion',
                        because,
                    },
                    prompt: 'How is the role compared with what you expected?',
                };
            }

            const readiness = context?.signals.promotion;

            return {
                step: {
                    key: 'career',
                    title: 'Talk about their next step here',
                    because,
                    link: readiness
                        ? {
                              href: personHref('promotion', employeeId),
                              label: `See their promotion readiness (${SURFACES.promotion.labels[readiness.tier] ?? readiness.tier})`,
                          }
                        : undefined,
                },
                prompt: 'Where do you want to be in a year, and do you see a way there here?',
            };
        }

        case 'monthly_salary':
            return {
                step: {
                    key: 'pay',
                    title: 'Check that their pay is fair for the role',
                    because,
                },
                prompt: 'Do you feel fairly paid for the work you do?',
            };

        case 'tenure_years':
            return below
                ? {
                      step: {
                          key: 'settling',
                          title: 'Ask how they are settling in',
                          because,
                      },
                      prompt: 'Is the job what you expected when you joined?',
                  }
                : {
                      step: {
                          key: 'growth',
                          title: 'Ask what would keep them growing here',
                          because,
                      },
                      prompt: 'What would make the next few years here worth staying for?',
                  };

        case 'employment_type':
            if (value === 'probationary' || value === 'contractual') {
                return {
                    step: {
                        key: 'regular',
                        title: 'Talk about becoming a regular employee',
                        because,
                    },
                    prompt: 'What would a regular position change for you?',
                };
            }

            return value === 'part_time'
                ? {
                      step: {
                          key: 'arrangement',
                          title: 'Ask whether part-time still suits them',
                          because,
                      },
                      prompt: 'Do your hours still work for you?',
                  }
                : null;

        // Their own quarterly answers (ADR 0115): the step is the reading's.
        case 'exhaustion':
        case 'physical_stress':
        case 'work_life_balance':
            return signStep('strain', because, employeeId, context);
        case 'job_security':
            return signStep('job_insecurity', because, employeeId, context);
        case 'commitment':
            return signStep('weak_commitment', because, employeeId, context);
        case 'deserved_promotion':
            return signStep('passed_over', because, employeeId, context);
        case 'environment_satisfaction':
            return signStep(
                'workplace_discomfort',
                because,
                employeeId,
                context,
            );
        case 'trainings_3y':
        case 'training_useful':
            return signStep('stalled_growth', because, employeeId, context);

        case 'withdrawal':
        case 'absences_90d':
        case 'lates_90d':
            return {
                step: {
                    key: 'attendance',
                    title: 'Ask what is behind the absences and late arrivals',
                    because: `${because} There can be many ordinary reasons, so ask before assuming.`,
                },
                prompt: 'Is anything making it hard to be at work right now?',
            };

        default:
            return null;
    }
}

/**
 * What to ask about a reading: a quarterly answer that raises the risk (ADR 0115), or
 * a clear sign on record the result itself does not rest on.
 */
const SIGN_STEPS: Record<string, { title: string; prompt: string }> = {
    strain: {
        title: 'Look at what is wearing them down',
        prompt: 'What is wearing you down at work right now?',
    },
    job_insecurity: {
        title: 'Talk about where their job stands',
        prompt: 'Is anything making you unsure about your job here?',
    },
    weak_commitment: {
        title: 'Ask what would make the work matter more to them',
        prompt: 'What would make you feel more part of what we do here?',
    },
    passed_over: {
        title: 'Talk about their next step here',
        prompt: 'What would a fair next step look like for you here?',
    },
    workplace_discomfort: {
        title: 'Ask about the people and conditions around them',
        prompt: 'What would make your workplace better to work in?',
    },
    stalled_growth: {
        title: 'Talk about training that would help them grow',
        prompt: 'What would you like to learn next?',
    },
    recognition_gap: {
        title: 'Recognise their work',
        prompt: 'Do you feel your work is noticed?',
    },
    rest: {
        title: 'Encourage them to take time off',
        prompt: 'When did you last have a proper break?',
    },
    workload_strain: {
        title: 'Look at their workload',
        prompt: 'Is your workload manageable?',
    },
    effort_reward: {
        title: 'Look at their workload and what they get for it',
        prompt: 'Does what you get back feel fair for what you put in?',
    },
    team_mood: {
        title: 'Ask how things are in their team',
        prompt: 'How are things in the team lately?',
    },
};

/** Where a reading's step can be acted on, when the app has a place for it. */
function signLink(
    key: string,
    employeeId: number,
    context: PredictionContext | null,
): NextStep['link'] {
    if (key === 'recognition_gap') {
        return { href: '/awards', label: 'Open Awards' };
    }

    if (key === 'stalled_growth') {
        return { href: '/training', label: 'Find training' };
    }

    const readiness = context?.signals.promotion;

    return key === 'passed_over' && readiness
        ? {
              href: personHref('promotion', employeeId),
              label: `See their promotion readiness (${SURFACES.promotion.labels[readiness.tier] ?? readiness.tier})`,
          }
        : undefined;
}

function signStep(
    key: string,
    because: string,
    employeeId: number,
    context: PredictionContext | null,
): { step: NextStep; prompt: string } {
    const copy = SIGN_STEPS[key];

    return {
        step: {
            key,
            title: copy.title,
            because,
            link: signLink(key, employeeId, context),
        },
        prompt: copy.prompt,
    };
}

/**
 * What to do next, most useful first: talk, then the reasons worth acting on, then the
 * clear signs on record. A reason that looks odd by itself never prompts a step.
 */
export function attritionSteps(
    score: RiskScore,
    run: RiskRun,
    context: PredictionContext | null,
    employeeId: number,
): NextStep[] {
    if (context?.offboarding) {
        return [
            {
                key: 'exit-interview',
                title: 'Hold the exit interview',
                because:
                    'Why they are leaving is the best clue to who might be next.',
                link: { href: '/offboarding', label: 'Open Offboarding' },
            },
        ];
    }

    const steps: NextStep[] = [];
    const prompts: string[] = [];
    const add = (step: NextStep, prompt: string) => {
        if (!steps.some((s) => s.key === step.key)) {
            steps.push(step);
            prompts.push(prompt);
        }
    };

    for (const factor of actionableReasons(score)) {
        const found = stepFor(factor, score, run, context, employeeId);

        if (found) {
            add(found.step, found.prompt);
        }
    }

    for (const sign of notableSigns(score)) {
        if (SIGN_STEPS[sign.key]) {
            const found = signStep(
                sign.key,
                `${sign.detail}.`,
                employeeId,
                context,
            );
            add(found.step, found.prompt);
        }
    }

    if (score.tier === 'low') {
        return steps.filter((s) => s.key in SIGN_STEPS).slice(0, 2);
    }

    return [
        {
            key: 'stay',
            title: 'Have a one-on-one talk',
            because: readsQuarterly(score)
                ? 'The system cannot see how they get on with their manager, other job offers, or what is happening at home. They can tell you.'
                : 'The system cannot see their workload, how they get on with their manager, or other job offers. They can tell you.',
            prompts: [
                ...new Set([
                    ...prompts,
                    'What would make you think about leaving?',
                ]),
            ].slice(0, 3),
        },
        ...steps,
    ].slice(0, 4);
}

/** A change HR could make, and what the system says it would do. */
export type Help = {
    key: string;
    title: string;
    /** The group they would be in. */
    tier: RiskTier;
    effect: 'helps' | 'no-difference' | 'hurts';
};

function scenarioTitle(scenario: RiskScenario, score: RiskScore): string {
    switch (scenario.key) {
        case 'training':
            return `More training (${count(Number(scenario.changes.trainings_3y), 'programme')} in 3 years)`;
        // A quarterly answer at its best for staying: what the person would have to
        // feel, which HR can only help bring about.
        case 'job_security':
            return 'If their job felt secure';
        case 'work_life_balance':
            return 'If balancing work and life were easy';
        case 'exhaustion':
            return 'If they were no longer exhausted';
        case 'physical_stress':
            return 'If the work no longer strained them physically';
        case 'deserved_promotion':
            return 'If they felt they got the promotion they deserve';
        case 'environment_satisfaction':
            return 'If they were satisfied with the work environment';
        case 'training_useful':
            return 'If training helped them';
        case 'promotion':
            return 'A promotion now';
        case 'regular':
            return 'Becoming a regular employee';
        case 'pay_band':
            return `A raise to ${formatInput('monthly_salary', scenario.changes.monthly_salary)} a month`;
        default:
            return score.explanation?.scenarios?.length === 3
                ? 'Both together'
                : 'All of these together';
    }
}

/**
 * What could help, most helpful first (the scenarios of ADRs 0099 and 0115, in words).
 * The model is held to the direction of each answer, so a change to an answer can
 * only lower the score or leave it.
 */
export function whatCouldHelp(score: RiskScore, run: RiskRun): Help[] {
    const tiers = run.reference?.tiers ?? { medium_from: 33, high_from: 66 };
    const tierOf = (value: number): RiskTier =>
        value >= tiers.high_from
            ? 'high'
            : value >= tiers.medium_from
              ? 'medium'
              : 'low';

    // Single changes first, most helpful first; everything at once comes last.
    return [...(score.explanation?.scenarios ?? [])]
        .sort(
            (a, b) =>
                Number(a.key === 'together') - Number(b.key === 'together') ||
                a.score - b.score,
        )
        .map((scenario) => {
            const move = scenario.score - score.score;

            return {
                key: scenario.key,
                title: scenarioTitle(scenario, score),
                tier: tierOf(scenario.score),
                effect:
                    move <= -REAL_CHANGE
                        ? 'helps'
                        : move >= REAL_CHANGE
                          ? 'hurts'
                          : 'no-difference',
            };
        });
}
