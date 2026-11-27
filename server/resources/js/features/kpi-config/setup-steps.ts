import { CalendarRange, Layers, Rocket, Ruler, Target } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { KpiSetupPageProps } from './types';

/**
 * The four things a company decides before it can appraise anybody, in the
 * order each depends on the one before (ADR 0110): how things are rated, what
 * is measured, how those are put together, and when reviews happen. A fifth,
 * `launch`, is where the guided setup hands over to appraising.
 */
export type SetupStepKey = 'scales' | 'criteria' | 'frameworks' | 'cycles';

export type GuideStepKey = SetupStepKey | 'launch';

export type SetupStep = {
    key: SetupStepKey;
    /** The noun, as the tab and the rail name it. */
    label: string;
    /** The question this step answers, in HR's words. */
    question: string;
    /** One sentence on what it is and why it comes here. */
    explainer: string;
    icon: LucideIcon;
};

export const SETUP_STEPS: SetupStep[] = [
    {
        key: 'scales',
        label: 'Rating scales',
        question: 'How will people be rated?',
        explainer:
            'The instruments an evaluator rates with — 1 to 5, a percentage, or named levels like “Proficient”.',
        icon: Ruler,
    },
    {
        key: 'criteria',
        label: 'Criteria',
        question: 'What will you measure?',
        explainer:
            'The qualities and results you review, each rated on a scale. Every framework draws from this one list.',
        icon: Target,
    },
    {
        key: 'frameworks',
        label: 'Frameworks',
        question: 'What does an appraisal look like?',
        explainer:
            'Criteria grouped into weighted sections, who it covers, and the words a result is reported in.',
        icon: Layers,
    },
    {
        key: 'cycles',
        label: 'Review cycles',
        question: 'When will you review?',
        explainer:
            'The window appraisals are conducted in. Appraisals can only be opened while a cycle is open.',
        icon: CalendarRange,
    },
];

export const LAUNCH_STEP = {
    key: 'launch' as const,
    label: 'Start reviewing',
    question: 'Ready to appraise',
    explainer: 'Open an appraisal for everyone in the cycle at once.',
    icon: Rocket,
};

export type StepStatus = {
    /** Whether the step holds what an appraisal needs from it. */
    done: boolean;
    /** "3 scales", "No open cycle" — the step in a few words. */
    summary: string;
    count: number;
};

const plural = (count: number, one: string, many: string) =>
    `${count} ${count === 1 ? one : many}`;

/**
 * Where each step stands, read from what the company already holds. A step is
 * done when an appraisal could use it: a scale to rate on, an active criterion,
 * a framework that is offered, and a cycle that is open.
 */
export function setupProgress(
    setup: Pick<
        KpiSetupPageProps,
        'scales' | 'criteria' | 'templates' | 'periods'
    >,
): Record<SetupStepKey, StepStatus> {
    const criteria = setup.criteria.filter((criterion) => criterion.is_active);
    const frameworks = setup.templates.filter((template) => template.is_active);
    const open = setup.periods.filter(
        (period) => period.status === 'open' && !period.is_archived,
    );

    return {
        scales: {
            done: setup.scales.length > 0,
            count: setup.scales.length,
            summary:
                setup.scales.length > 0
                    ? plural(setup.scales.length, 'scale', 'scales')
                    : 'None yet',
        },
        criteria: {
            done: criteria.length > 0,
            count: criteria.length,
            summary:
                criteria.length > 0
                    ? plural(criteria.length, 'criterion', 'criteria')
                    : 'None yet',
        },
        frameworks: {
            done: frameworks.length > 0,
            count: frameworks.length,
            summary:
                frameworks.length > 0
                    ? plural(frameworks.length, 'framework', 'frameworks')
                    : 'None yet',
        },
        cycles: {
            done: open.length > 0,
            count: setup.periods.length,
            summary:
                open.length > 0
                    ? `${open[0].name} is open`
                    : setup.periods.length > 0
                      ? 'None open yet'
                      : 'None yet',
        },
    };
}

/** The first step still to do, or `launch` when everything is in place. */
export function firstOpenStep(
    progress: Record<SetupStepKey, StepStatus>,
): GuideStepKey {
    return (
        SETUP_STEPS.find((step) => !progress[step.key].done)?.key ?? 'launch'
    );
}

/** How many of the four steps are done. */
export function stepsDone(progress: Record<SetupStepKey, StepStatus>): number {
    return SETUP_STEPS.filter((step) => progress[step.key].done).length;
}

/**
 * Cycles worth suggesting from today: the current quarter, half and year, so
 * a first cycle is two clicks rather than a calendar exercise.
 */
export function suggestedCycles(today = new Date()): {
    key: string;
    name: string;
    start_date: string;
    end_date: string;
    hint: string;
}[] {
    const year = today.getFullYear();
    const quarter = Math.floor(today.getMonth() / 3);
    const half = today.getMonth() < 6 ? 0 : 1;

    const iso = (y: number, m: number, d: number) =>
        `${y}-${String(m + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
    const lastDay = (y: number, m: number) => new Date(y, m + 1, 0).getDate();

    return [
        {
            key: 'quarter',
            name: `Q${quarter + 1} ${year} Review`,
            start_date: iso(year, quarter * 3, 1),
            end_date: iso(
                year,
                quarter * 3 + 2,
                lastDay(year, quarter * 3 + 2),
            ),
            hint: 'Quarterly check-ins',
        },
        {
            key: 'half',
            name: `${half === 0 ? 'H1' : 'H2'} ${year} Review`,
            start_date: iso(year, half * 6, 1),
            end_date: iso(year, half * 6 + 5, lastDay(year, half * 6 + 5)),
            hint: 'Twice a year',
        },
        {
            key: 'year',
            name: `${year} Annual Review`,
            start_date: iso(year, 0, 1),
            end_date: iso(year, 11, 31),
            hint: 'Once a year',
        },
    ];
}
