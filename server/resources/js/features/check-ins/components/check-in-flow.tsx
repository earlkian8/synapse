import { router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    Eye,
    LockKeyhole,
    SkipForward,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import {
    MOOD_WORDS,
    answerLabel,
    engagementOf,
    monthName,
    rhythmWord,
} from '../constants';
import { checkInRoutes } from '../routes';
import type {
    AnswerKey,
    Answers,
    PulseAnswers,
    PulseKey,
    PulseOverview,
    PulseQuestion,
    Question,
    Rhythm,
} from '../types';
import { MoodFace } from './mood-face';

/** The most a private note may hold (CheckInQuestions::NOTE_MAX). */
const NOTE_MAX = 500;

/**
 * Whether the person takes the quarterly questions this time: not yet asked,
 * answering them, or "not this quarter".
 */
type PulseMode = 'undecided' | 'answering' | 'declined';

type Step =
    | { kind: 'ask'; question: Question }
    | { kind: 'gate' }
    | { kind: 'pulse'; question: PulseQuestion }
    | { kind: 'review' };

/**
 * This period's check-in, one question at a time (ADR 0102). The face beside the
 * questions wears the mood answer; nothing else moves it. Choosing an answer moves on
 * by itself, a number key chooses one, and the last step reads every answer back,
 * with a note only the person can read, before anything is saved.
 *
 * It asks what the server says this check-in asks (ADR 0120): all six, or — under a
 * rhythm shorter than a month, once the month's six are given — the mood alone,
 * which is one choice and then the read-back.
 *
 * Once a quarter it also asks the quarterly questions (ADR 0115). They are not
 * confidential, so they come after a gate that says so; every one can be skipped,
 * and the whole set put off. Their steps are drawn open, not solid, in the
 * progress, and the footer says who sees them while they are on screen.
 */
export function CheckInFlow({
    questions,
    periodLabel,
    rhythm,
    initial,
    pulse,
    onDone,
    onCancel,
}: {
    /** The questions this check-in asks. */
    questions: Question[];
    periodLabel: string;
    rhythm: Rhythm;
    /** This period's answers when changing them. */
    initial?: {
        answers: Partial<Record<AnswerKey, number | null>>;
        note: string | null;
    } | null;
    /** The quarterly questions, when the server knows them. */
    pulse?: PulseOverview;
    onDone: () => void;
    onCancel?: () => void;
}) {
    const asked = pulse?.ask ? pulse : undefined;
    const given = asked?.current ?? null;

    const [answers, setAnswers] = useState<Partial<Answers>>(() =>
        // Only the answers this check-in asks: a quick one sends the mood alone.
        Object.fromEntries(
            questions
                .map((q) => [q.key, initial?.answers[q.key] ?? undefined])
                .filter(([, value]) => value !== undefined && value !== null),
        ),
    );
    const [pulseAnswers, setPulseAnswers] = useState<Partial<PulseAnswers>>(
        given?.answers ?? {},
    );
    const [pulseMode, setPulseMode] = useState<PulseMode>(
        given ? (given.answered > 0 ? 'answering' : 'declined') : 'undecided',
    );
    const [note, setNote] = useState(initial?.note ?? '');
    const [saving, setSaving] = useState(false);
    // Changing one answer from the read-back returns to it once chosen.
    const [returning, setReturning] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const steps: Step[] = [
        ...questions.map((question) => ({ kind: 'ask' as const, question })),
        ...(asked
            ? [
                  { kind: 'gate' as const },
                  ...(pulseMode === 'answering'
                      ? asked.questions.map((question) => ({
                            kind: 'pulse' as const,
                            question,
                        }))
                      : []),
              ]
            : []),
        { kind: 'review' },
    ];
    const reviewAt = steps.length - 1;
    const gateAt = questions.length;

    const [step, setStep] = useState(initial ? reviewAt : 0);
    const current = steps[Math.min(step, reviewAt)];
    const onQuarterly = current.kind === 'gate' || current.kind === 'pulse';

    const answered =
        current.kind === 'ask'
            ? answers[current.question.key] !== undefined
            : current.kind === 'pulse'
              ? pulseAnswers[current.question.key] !== undefined
              : true;

    // Move on once the choice has been seen: to the next question, or back to the
    // read-back when only this answer was being changed.
    const advance = () => {
        const next = returning ? reviewAt : step + 1;
        setReturning(false);
        window.setTimeout(() => setStep((s) => (s === step ? next : s)), 260);
    };

    const choose = (key: AnswerKey, value: number) => {
        setAnswers((now) => ({ ...now, [key]: value }));
        advance();
    };

    const choosePulse = (key: PulseKey, value: number | null) => {
        setPulseAnswers((now) => ({ ...now, [key]: value }));
        advance();
    };

    const takePulse = (take: boolean) => {
        setPulseMode(take ? 'answering' : 'declined');
        setReturning(false);
        // Answering: the first quarterly question. Declining removes the eight
        // steps, so the same index is the read-back.
        setStep(gateAt + 1);
    };

    // A number key answers: on the monthly scales the number itself (1–5, or 0–6
    // for how often); on a quarterly question, its option by position (1, 2, 3).
    useEffect(() => {
        if (current.kind !== 'ask' && current.kind !== 'pulse') {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;

            if (
                target?.closest('textarea, input') ||
                event.metaKey ||
                event.ctrlKey ||
                event.altKey ||
                event.key.length !== 1
            ) {
                return;
            }

            const n = Number(event.key);

            if (Number.isNaN(n)) {
                return;
            }

            if (
                current.kind === 'ask' &&
                n >= current.question.min &&
                n <= current.question.max
            ) {
                event.preventDefault();
                choose(current.question.key, n);
            } else if (
                current.kind === 'pulse' &&
                n >= 1 &&
                n <= current.question.options.length
            ) {
                event.preventDefault();
                choosePulse(
                    current.question.key,
                    current.question.options[n - 1].value,
                );
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    });

    const save = () => {
        setSaving(true);
        setError(null);

        // Every quarterly answer is sent, a skipped one as null; "not this quarter"
        // is all of them null. Never having reached the gate sends none.
        const pulsePayload =
            asked && pulseMode !== 'undecided'
                ? Object.fromEntries(
                      asked.questions.map((q) => [
                          q.key,
                          pulseMode === 'answering'
                              ? (pulseAnswers[q.key] ?? null)
                              : null,
                      ]),
                  )
                : null;

        router.post(
            checkInRoutes.store,
            {
                ...answers,
                note: note.trim() || null,
                ...(pulsePayload ? { pulse: pulsePayload } : {}),
            },
            {
                preserveScroll: true,
                onSuccess: () => onDone(),
                onError: (errors) =>
                    setError(
                        Object.values(errors)[0] ??
                            'The check-in could not be saved.',
                    ),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <section
            aria-label={`${periodLabel} check-in`}
            className="grid overflow-hidden rounded-2xl border border-sidebar-border/70 bg-card md:grid-cols-[minmax(0,15rem)_minmax(0,1fr)] dark:border-sidebar-border"
        >
            {/* The face, and the mood in words. */}
            <div className="flex flex-row items-center gap-4 border-b border-sidebar-border/70 bg-muted/40 px-6 py-5 md:flex-col md:justify-center md:gap-3 md:border-r md:border-b-0 md:py-10 dark:border-sidebar-border">
                <MoodFace
                    mood={answers.mood ?? null}
                    size={132}
                    className="size-20 md:size-[132px]"
                />
                <div className="flex min-w-0 flex-col md:items-center">
                    <p
                        className="text-3xl font-semibold tracking-tight md:text-4xl"
                        aria-live="polite"
                    >
                        {answers.mood ? MOOD_WORDS[answers.mood - 1] : '…'}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {periodLabel}
                    </p>
                </div>
            </div>

            <div className="flex min-w-0 flex-col gap-6 p-5 sm:p-7">
                <Progress
                    steps={steps}
                    step={step}
                    answers={answers}
                    pulseAnswers={pulseAnswers}
                    pulseMode={pulseMode}
                    onStep={(i) => {
                        setReturning(false);
                        setStep(i);
                    }}
                />

                {current.kind === 'ask' && (
                    <div
                        key={current.question.key}
                        className="flex flex-col gap-5"
                    >
                        <div className="flex flex-col gap-1.5">
                            {current.question.lead && (
                                <p className="text-sm text-muted-foreground">
                                    {current.question.lead}
                                </p>
                            )}
                            <h2 className="text-xl font-semibold tracking-tight text-balance sm:text-2xl">
                                {current.question.prompt}
                            </h2>
                        </div>
                        {current.question.key === 'mood' ? (
                            <MoodChoices
                                value={answers.mood}
                                onChoose={(v) => choose('mood', v)}
                            />
                        ) : (
                            <ScaleChoices
                                question={current.question}
                                value={answers[current.question.key]}
                                onChoose={(v) =>
                                    choose(current.question.key, v)
                                }
                            />
                        )}
                    </div>
                )}

                {current.kind === 'gate' && asked && (
                    <PulseGate
                        pulse={asked}
                        mode={pulseMode}
                        onTake={takePulse}
                    />
                )}

                {current.kind === 'pulse' && (
                    <div
                        key={current.question.key}
                        className="flex flex-col gap-5"
                    >
                        <h2 className="text-xl font-semibold tracking-tight text-balance sm:text-2xl">
                            {current.question.prompt}
                        </h2>
                        <PulseChoices
                            question={current.question}
                            value={pulseAnswers[current.question.key]}
                            onChoose={(v) =>
                                choosePulse(current.question.key, v)
                            }
                        />
                    </div>
                )}

                {current.kind === 'review' && (
                    <Review
                        rhythm={rhythm}
                        questions={questions}
                        answers={answers as Answers}
                        note={note}
                        onNote={setNote}
                        onStep={(i) => {
                            setReturning(true);
                            setStep(i);
                        }}
                        pulse={asked}
                        pulseAnswers={pulseAnswers}
                        pulseMode={pulseMode}
                        onPulseStep={(i) => {
                            setReturning(true);
                            setStep(gateAt + 1 + i);
                        }}
                        onGate={() => {
                            setReturning(false);
                            setStep(gateAt);
                        }}
                    />
                )}

                {error && (
                    <p className="text-sm text-destructive" role="alert">
                        {error}
                    </p>
                )}

                <div className="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                    {onQuarterly ? (
                        <p className="flex max-w-md items-start gap-2 text-xs">
                            <Eye
                                className="mt-0.5 size-3.5 shrink-0"
                                aria-hidden
                            />
                            Not confidential. These go into how HR reads your
                            risk of leaving, with the answers that moved it.
                        </p>
                    ) : (
                        <p className="flex max-w-md items-start gap-2 text-xs text-muted-foreground">
                            <LockKeyhole
                                className="mt-0.5 size-3.5 shrink-0"
                                aria-hidden
                            />
                            Confidential. No one at your company sees your
                            check-in answers, only results for groups of five or
                            more.
                        </p>
                    )}
                    <div className="flex items-center gap-2">
                        {step > 0 ? (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setReturning(false);
                                    setStep(step - 1);
                                }}
                            >
                                <ArrowLeft className="size-4" />
                                Back
                            </Button>
                        ) : (
                            onCancel && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={onCancel}
                                >
                                    Cancel
                                </Button>
                            )
                        )}
                        {current.kind === 'review' && (
                            <Button
                                type="button"
                                onClick={save}
                                disabled={saving}
                            >
                                <Check className="size-4" />
                                {saving ? 'Saving…' : 'Save check-in'}
                            </Button>
                        )}
                        {current.kind === 'ask' && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setStep(step + 1)}
                                disabled={!answered}
                            >
                                Next
                                <ArrowRight className="size-4" />
                            </Button>
                        )}
                        {current.kind === 'pulse' &&
                            (answered ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setStep(step + 1)}
                                >
                                    Next
                                    <ArrowRight className="size-4" />
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        choosePulse(current.question.key, null)
                                    }
                                >
                                    Skip this one
                                    <SkipForward className="size-4" />
                                </Button>
                            ))}
                    </div>
                </div>
            </div>
        </section>
    );
}

/**
 * Where the person is: a segment per question, filled once answered. The monthly
 * questions are solid; the quarterly ones are drawn open, after an eye, because HR
 * sees what they do to the person's reading.
 */
function Progress({
    steps,
    step,
    answers,
    pulseAnswers,
    pulseMode,
    onStep,
}: {
    steps: Step[];
    step: number;
    answers: Partial<Answers>;
    pulseAnswers: Partial<PulseAnswers>;
    pulseMode: PulseMode;
    onStep: (step: number) => void;
}) {
    const months = steps.filter((s) => s.kind === 'ask').length;
    const pulses = steps.filter((s) => s.kind === 'pulse').length;
    const hasGate = steps.some((s) => s.kind === 'gate');
    const current = steps[step];
    const label =
        current.kind === 'ask'
            ? months === 1
                ? 'One question'
                : `Question ${step + 1} of ${months}`
            : current.kind === 'gate'
              ? 'Once a quarter'
              : current.kind === 'pulse'
                ? `Quarterly question ${step - months} of ${pulses}`
                : 'Read it back, then save';

    const done = (s: Step): boolean =>
        s.kind === 'ask'
            ? answers[s.question.key] !== undefined
            : s.kind === 'pulse'
              ? pulseAnswers[s.question.key] !== undefined
              : s.kind === 'gate'
                ? pulseMode !== 'undecided'
                : false;

    const segment = (s: Step, i: number) => {
        const isDone = done(s);
        const open = s.kind !== 'ask';
        const name =
            s.kind === 'ask'
                ? `Question ${i + 1}`
                : s.kind === 'gate'
                  ? 'The quarterly questions'
                  : `Quarterly question ${i - months}`;

        return (
            <li key={i} className="flex-1">
                <button
                    type="button"
                    onClick={() => isDone && onStep(i)}
                    disabled={!isDone}
                    aria-label={`${name}${isDone ? ', answered' : ''}`}
                    aria-current={i === step ? 'step' : undefined}
                    className={cn(
                        'block h-1.5 w-full rounded-full transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        open
                            ? cn(
                                  'border',
                                  i === step
                                      ? 'border-foreground bg-foreground/25'
                                      : isDone
                                        ? 'border-foreground/45 hover:border-foreground/70'
                                        : 'border-border',
                              )
                            : i === step
                              ? 'bg-foreground'
                              : isDone
                                ? 'bg-foreground/35 hover:bg-foreground/60'
                                : 'bg-muted',
                    )}
                />
            </li>
        );
    };

    // The quarterly group: its eight questions once taken, else the gate alone.
    const quarterly = steps
        .map((s, i) => [s, i] as const)
        .filter(([s]) => (pulses > 0 ? s.kind === 'pulse' : s.kind === 'gate'));

    return (
        <div className="flex flex-col gap-2">
            <p className="text-xs font-medium text-muted-foreground">{label}</p>
            <div className="flex items-center gap-2.5">
                <ol
                    className="flex flex-[6] gap-1.5"
                    aria-label="This check-in's questions"
                >
                    {steps.map((s, i) =>
                        s.kind === 'ask' ? segment(s, i) : null,
                    )}
                </ol>
                {hasGate && (
                    <>
                        <Eye
                            className="size-3.5 shrink-0 text-muted-foreground"
                            aria-hidden
                        />
                        <ol
                            className={cn(
                                'flex gap-1.5',
                                pulses > 0 ? 'flex-[8]' : 'flex-1',
                            )}
                            aria-label="This quarter's questions"
                        >
                            {quarterly.map(([s, i]) => segment(s, i))}
                        </ol>
                    </>
                )}
            </div>
        </div>
    );
}

/**
 * The step between the monthly six and the quarterly eight: what they are for, who
 * sees what, and the choice to answer them or not this quarter.
 */
function PulseGate({
    pulse,
    mode,
    onTake,
}: {
    pulse: PulseOverview;
    mode: PulseMode;
    onTake: (take: boolean) => void;
}) {
    return (
        <div className="flex flex-col gap-5">
            <div className="flex flex-col gap-2">
                <h2 className="text-xl font-semibold tracking-tight text-balance sm:text-2xl">
                    Eight more, once a quarter
                </h2>
                <p className="max-w-prose text-sm text-muted-foreground">
                    {pulse.purpose}
                </p>
            </div>

            <div className="flex max-w-prose gap-3 rounded-xl border-2 border-dashed border-foreground/30 px-4 py-3.5">
                <Eye className="mt-0.5 size-4 shrink-0" aria-hidden />
                <p className="text-sm">{pulse.notice}</p>
            </div>

            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant={mode === 'declined' ? 'outline' : 'default'}
                    onClick={() => onTake(true)}
                >
                    Answer them
                    <ArrowRight className="size-4" />
                </Button>
                <Button
                    type="button"
                    variant={mode === 'declined' ? 'secondary' : 'ghost'}
                    onClick={() => onTake(false)}
                >
                    Not this quarter
                </Button>
            </div>
            <p className="text-xs text-muted-foreground">
                Putting them off asks again in {monthName(pulse.next_quarter)}.
                Either way, your other answers stay confidential.
            </p>
        </div>
    );
}

/**
 * A quarterly question's answers, two or three, in ink like the monthly scales:
 * an answer is how things are, not good or bad news.
 */
function PulseChoices({
    question,
    value,
    onChoose,
}: {
    question: PulseQuestion;
    value: number | null | undefined;
    onChoose: (value: number) => void;
}) {
    return (
        <div className="flex flex-col gap-2">
            <div
                role="radiogroup"
                aria-label={question.prompt}
                className={cn(
                    'grid gap-2',
                    question.options.length === 2
                        ? 'grid-cols-2'
                        : 'grid-cols-3',
                )}
            >
                {question.options.map((option, i) => {
                    const selected = option.value === value;

                    return (
                        <button
                            key={option.value}
                            type="button"
                            role="radio"
                            aria-checked={selected}
                            onClick={() => onChoose(option.value)}
                            className={cn(
                                'flex items-center justify-between gap-2 rounded-xl border px-4 py-3.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                selected
                                    ? 'border-foreground bg-foreground text-background'
                                    : 'border-border hover:border-foreground/40 hover:bg-muted/40',
                            )}
                        >
                            <span className="text-sm font-medium">
                                {option.label}
                            </span>
                            <kbd
                                className={cn(
                                    'hidden text-[11px] tabular-nums sm:inline',
                                    selected
                                        ? 'text-background/70'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {i + 1}
                            </kbd>
                        </button>
                    );
                })}
            </div>
            {value === null && (
                <p className="text-xs text-muted-foreground">
                    Skipped. Choose an answer if you change your mind.
                </p>
            )}
        </div>
    );
}

/** Five faces, the mood each stands for under it. */
function MoodChoices({
    value,
    onChoose,
}: {
    value: number | undefined;
    onChoose: (value: number) => void;
}) {
    return (
        <div
            role="radiogroup"
            aria-label="Mood"
            className="grid grid-cols-5 gap-1.5 sm:gap-3"
        >
            {MOOD_WORDS.map((word, i) => {
                const mood = i + 1;
                const selected = value === mood;

                return (
                    <button
                        key={word}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        onClick={() => onChoose(mood)}
                        className={cn(
                            'group flex flex-col items-center gap-1.5 rounded-xl border px-1 py-3 transition-[border-color,background-color] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:py-4',
                            selected
                                ? 'border-foreground bg-muted/60'
                                : 'border-transparent hover:border-border hover:bg-muted/40',
                        )}
                    >
                        <MoodFace
                            mood={mood}
                            size={52}
                            className={cn(
                                'size-10 transition-transform duration-200 motion-safe:group-hover:-translate-y-0.5 sm:size-[52px]',
                                value !== undefined &&
                                    !selected &&
                                    'opacity-55',
                            )}
                        />
                        <span
                            className={cn(
                                'text-xs sm:text-sm',
                                selected
                                    ? 'font-semibold'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {word}
                        </span>
                        <span className="sr-only">Key {mood}</span>
                    </button>
                );
            })}
        </div>
    );
}

/**
 * A scale as a row of steps (five for agreement, seven for how often), drawn in ink
 * rather than mood colours: an answer here is a fact, not good or bad news.
 */
function ScaleChoices({
    question,
    value,
    onChoose,
}: {
    question: Question;
    value: number | undefined;
    onChoose: (value: number) => void;
}) {
    const picked = question.options.find((o) => o.value === value);
    const frequency = question.options.length === 7;

    return (
        <div className="flex flex-col gap-3">
            <div
                role="radiogroup"
                aria-label={question.prompt}
                className={cn(
                    'grid gap-1.5',
                    frequency ? 'grid-cols-7' : 'grid-cols-5',
                )}
            >
                {question.options.map((option) => {
                    const selected = option.value === value;
                    const below = value !== undefined && option.value < value;

                    return (
                        <button
                            key={option.value}
                            type="button"
                            role="radio"
                            aria-checked={selected}
                            aria-label={
                                option.hint
                                    ? `${option.label}: ${option.hint}`
                                    : option.label
                            }
                            onClick={() => onChoose(option.value)}
                            className={cn(
                                'group flex flex-col items-center gap-2 rounded-lg px-0.5 py-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            )}
                        >
                            <span
                                className={cn(
                                    'h-9 w-full rounded-md border transition-colors',
                                    selected
                                        ? 'border-foreground bg-foreground'
                                        : below
                                          ? 'border-foreground/25 bg-foreground/15'
                                          : 'border-border bg-muted/40 group-hover:border-foreground/40',
                                )}
                            />
                            {!frequency && (
                                <span
                                    className={cn(
                                        'text-center text-[11px] leading-tight sm:text-xs',
                                        selected
                                            ? 'font-semibold'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {option.label}
                                </span>
                            )}
                        </button>
                    );
                })}
            </div>
            {frequency && (
                <div className="flex items-baseline justify-between gap-3 text-xs text-muted-foreground">
                    <span>{question.options[0].label}</span>
                    <span
                        className="text-center text-sm text-foreground"
                        aria-live="polite"
                    >
                        {picked ? (
                            <>
                                <span className="font-semibold">
                                    {picked.label}
                                </span>
                                {picked.hint && (
                                    <span className="text-muted-foreground">
                                        {' '}
                                        ({picked.hint.toLowerCase()})
                                    </span>
                                )}
                            </>
                        ) : (
                            'Choose how often'
                        )}
                    </span>
                    <span>{question.options.at(-1)?.label}</span>
                </div>
            )}
        </div>
    );
}

/** Every answer read back, each one a step to change, and the private note. */
function Review({
    rhythm,
    questions,
    answers,
    note,
    onNote,
    onStep,
    pulse,
    pulseAnswers,
    pulseMode,
    onPulseStep,
    onGate,
}: {
    rhythm: Rhythm;
    questions: Question[];
    answers: Answers;
    note: string;
    onNote: (note: string) => void;
    onStep: (step: number) => void;
    /** The quarterly questions, when this check-in asks them. */
    pulse?: PulseOverview;
    pulseAnswers: Partial<PulseAnswers>;
    pulseMode: PulseMode;
    onPulseStep: (index: number) => void;
    onGate: () => void;
}) {
    const engagement = engagementOf(answers);

    return (
        <div className="flex flex-col gap-5">
            <div className="flex flex-col gap-1">
                <h2 className="text-xl font-semibold tracking-tight sm:text-2xl">
                    Here is your {rhythmWord(rhythm)}
                </h2>
                {engagement !== null && (
                    <p className="text-sm text-muted-foreground">
                        Engagement {engagement.toFixed(1)} of 6, from your three
                        answers about energy, enthusiasm and focus.
                    </p>
                )}
            </div>
            <dl className="divide-y divide-border rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                {questions.map((q, i) => (
                    <div
                        key={q.key}
                        className="flex items-center justify-between gap-4 px-4 py-2.5"
                    >
                        <dt className="min-w-0 text-sm text-muted-foreground">
                            {q.prompt}
                        </dt>
                        <dd className="flex shrink-0 items-center gap-3 text-sm font-medium">
                            {answerLabel(questions, q.key, answers[q.key])}
                            <ChangeButton onClick={() => onStep(i)} />
                        </dd>
                    </div>
                ))}
            </dl>

            {pulse && (
                <section className="flex flex-col gap-2">
                    <h3 className="flex items-center gap-2 text-sm font-semibold">
                        <Eye className="size-4" aria-hidden />
                        This quarter&rsquo;s questions
                    </h3>
                    {pulseMode === 'answering' ? (
                        <dl className="divide-y divide-border rounded-xl border-2 border-dashed border-foreground/25">
                            {pulse.questions.map((q, i) => {
                                const value = pulseAnswers[q.key];

                                return (
                                    <div
                                        key={q.key}
                                        className="flex items-center justify-between gap-4 px-4 py-2.5"
                                    >
                                        <dt className="min-w-0 text-sm text-muted-foreground">
                                            {q.prompt}
                                        </dt>
                                        <dd className="flex shrink-0 items-center gap-3 text-sm font-medium">
                                            {value === null ||
                                            value === undefined ? (
                                                <span className="font-normal text-muted-foreground">
                                                    Skipped
                                                </span>
                                            ) : (
                                                q.options.find(
                                                    (o) => o.value === value,
                                                )?.label
                                            )}
                                            <ChangeButton
                                                onClick={() => onPulseStep(i)}
                                            />
                                        </dd>
                                    </div>
                                );
                            })}
                        </dl>
                    ) : (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border-2 border-dashed border-foreground/25 px-4 py-3">
                            <p className="text-sm text-muted-foreground">
                                {pulseMode === 'declined'
                                    ? `Not this quarter. You'll be asked again in ${monthName(pulse.next_quarter)}.`
                                    : 'Not answered yet.'}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={onGate}
                            >
                                {pulseMode === 'declined'
                                    ? 'Answer them after all'
                                    : 'Answer them'}
                            </Button>
                        </div>
                    )}
                    <p className="text-xs text-muted-foreground">
                        {pulse.notice}
                    </p>
                </section>
            )}

            <label className="flex flex-col gap-1.5">
                <span className="flex items-center justify-between text-sm font-medium">
                    A note for yourself
                    <span className="flex items-center gap-1 text-xs font-normal text-muted-foreground">
                        <LockKeyhole className="size-3" aria-hidden />
                        Only you can read it
                    </span>
                </span>
                <textarea
                    value={note}
                    onChange={(e) => onNote(e.target.value.slice(0, NOTE_MAX))}
                    rows={3}
                    maxLength={NOTE_MAX}
                    placeholder={`What made the ${rhythmWord(rhythm)} what it was? (optional)`}
                    className="min-h-20 rounded-lg border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
                <span className="self-end text-[11px] text-muted-foreground tabular-nums">
                    {note.length}/{NOTE_MAX}
                </span>
            </label>
        </div>
    );
}

function ChangeButton({ onClick }: { onClick: () => void }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="text-xs font-normal text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
        >
            Change
        </button>
    );
}
