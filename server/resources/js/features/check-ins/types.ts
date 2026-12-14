/** The answer keys, in the order the check-in asks them (CheckInQuestions). */
export type AnswerKey =
    | 'mood'
    | 'satisfaction'
    | 'energy'
    | 'enthusiasm'
    | 'immersion'
    | 'leave_thoughts';

export type Answers = Record<AnswerKey, number>;

/** How often the company checks in (CheckInRhythm; ADR 0120). */
export type Rhythm =
    'daily' | 'weekly' | 'fortnightly' | 'monthly' | 'quarterly';

export type QuestionOption = {
    value: number;
    label: string;
    /** How often a frequency means, e.g. "A few times a month". */
    hint: string | null;
};

export type Question = {
    key: AnswerKey;
    prompt: string;
    /** What stretch "how often" covers, e.g. "Over the past month, how often…". */
    lead: string | null;
    group: 'mood' | 'satisfaction' | 'engagement' | 'leaving';
    min: number;
    max: number;
    options: QuestionOption[];
};

/** One of the person's own check-ins — only ever served to them. */
export type MyCheckIn = {
    id: number;
    /** The period's first day, YYYY-MM-DD. */
    period: string;
    period_end: string;
    /** "December 2026", "Week of 14 December 2026", … */
    period_label: string;
    rhythm: Rhythm;
    /** Whether it asked all six; a quick one holds the mood alone. */
    full: boolean;
    /** Every answer but the mood is null on a quick check-in. */
    answers: { mood: number } & Record<
        Exclude<AnswerKey, 'mood'>,
        number | null
    >;
    /** UWES-3: the mean of energy, enthusiasm and immersion, 0–6; null when not asked. */
    engagement: number | null;
    /** For the person alone. */
    note: string | null;
    submitted_at: string;
};

/** The quarterly questions' keys (CheckInPulseQuestions; ADR 0115). */
export type PulseKey =
    | 'job_security'
    | 'work_life_balance'
    | 'exhaustion'
    | 'physical_stress'
    | 'commitment'
    | 'deserved_promotion'
    | 'environment_satisfaction'
    | 'training_useful';

/** A quarterly answer's code, or null for a question skipped. */
export type PulseAnswers = Record<PulseKey, number | null>;

export type PulseQuestion = {
    key: PulseKey;
    prompt: string;
    /** The survey question it comes from. */
    survey: number;
    max: number;
    options: { value: number; label: string }[];
};

/**
 * The quarterly questions as the person sees them (ADR 0115). Unlike the monthly
 * six, they go into the person's own attrition-risk reading, which HR sees.
 */
export type PulseOverview = {
    enabled: boolean;
    /** Whether this check-in asks them: none yet this quarter, or given with this month's. */
    ask: boolean;
    quarter: string;
    quarter_label: string;
    next_quarter: string;
    current: {
        quarter: string;
        answers: PulseAnswers;
        /** How many were answered, not skipped; 0 is "not this quarter". */
        answered: number;
        submitted_at: string;
    } | null;
    questions: PulseQuestion[];
    purpose: string;
    notice: string;
};

/** One period of the person's own strip, oldest first. */
export type CheckInSlot = {
    period: string;
    /** "14", "14 Dec", "Dec", "Q4". */
    label: string;
    /** The period in full: "Monday, 14 December 2026". */
    title: string;
    status: 'answered' | 'open' | 'missed' | 'off' | 'upcoming';
    /** Why a day asked nothing, under a daily rhythm. */
    off: 'rest_day' | 'holiday' | 'leave' | null;
    mood: number | null;
};

export type CheckInOverview = {
    enabled: boolean;
    has_employee: boolean;
    rhythm: Rhythm;
    /** "Every week". */
    rhythm_name: string;
    period: string;
    period_end: string;
    period_label: string;
    /** "today", "this week", "these two weeks", "this month", "this quarter". */
    period_noun: string;
    days_left: number;
    /** Why today asks nothing under a daily rhythm. */
    off: 'rest_day' | 'holiday' | 'leave' | null;
    /** "your rest day", "a holiday", … */
    off_label: string | null;
    /** Whether this period's check-in asks all six, or the mood alone. */
    full: boolean;
    current: MyCheckIn | null;
    /** Every check-in of the strip's span, newest first. */
    entries: MyCheckIn[];
    slots: CheckInSlot[];
    /** "Your year", "Your last 12 weeks", … */
    strip_label: string;
    /** The questions this check-in asks. */
    questions: Question[];
    /** Every question, to read back an earlier full check-in. */
    all_questions: Question[];
    /** Absent from a server that predates the quarterly questions. */
    pulse?: PulseOverview;
};

export type MyCheckInPageProps = { overview: CheckInOverview };

/**
 * A group's figures; only `answers` when it is too small to show (< 5). `answers`
 * counts people, each once however often they checked in. The five measures only a
 * full check-in answers are held to the bar on their own (`full_shown`).
 */
export type GroupResult = {
    answers: number;
    shown: boolean;
    /** People who gave the full six in the window. */
    full_answers?: number;
    full_shown?: boolean;
    mood?: number;
    satisfaction?: number;
    engagement?: number;
    /** The share who often or always think about leaving, 0–1. */
    leave_share?: number;
    /** How many people's mood rounds to each step, Rough → Great. */
    moods?: [number, number, number, number, number];
};

export type DepartmentResult = GroupResult & {
    id: number | null;
    name: string;
    /** Active people in the department. */
    people: number;
};

export type PeriodResults = {
    window: Rhythm;
    period: string;
    period_end: string;
    period_label: string;
    company: GroupResult & { people: number };
    departments: DepartmentResult[];
    /** Departments too small to show alone, pooled (or null when none). */
    others: (GroupResult & { teams: number }) | null;
};

export type TrendPoint = GroupResult & {
    period: string;
    period_label: string;
    /** "Dec", "14 Dec", "Q4", "14". */
    short_label: string;
};

export type ResultsPageProps = {
    results: PeriodResults;
    trend: TrendPoint[];
    /** The window the results are read over. */
    window: Rhythm;
    /** The windows the company's rhythm allows. */
    windows: { value: Rhythm; label: string }[];
    periods: { value: string; label: string }[];
    questions: Question[];
    min_group: number;
    enabled: boolean;
    /** Whether the check-in also asks the quarterly questions (ADR 0115). */
    pulse_enabled: boolean;
    rhythm: Rhythm;
    rhythms: { value: Rhythm; label: string }[];
    can: { manage: boolean };
};
