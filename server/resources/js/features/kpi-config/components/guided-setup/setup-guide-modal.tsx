import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    ClipboardCheck,
    ExternalLink,
    Eye,
} from 'lucide-react';
import { useState } from 'react';
import {
    Modal,
    ModalBody,
    ModalContent,
    ModalFooter,
    ModalHeader,
    ModalIcon,
} from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import {
    firstOpenStep,
    LAUNCH_STEP,
    SETUP_STEPS,
    setupProgress,
    stepsDone,
} from '../../setup-steps';
import type { GuideStepKey, SetupStepKey, StepStatus } from '../../setup-steps';
import type { KpiSetupPageProps } from '../../types';
import { CriterionForm } from '../criterion-modal';
import { FrameworkForm } from '../framework-modal';
import { PeriodForm } from '../period-modal';
import { RatingScaleForm } from '../rating-scale-modal';
import { CriteriaStep } from './criteria-step';
import { CyclesStep } from './cycles-step';
import { FrameworksStep } from './frameworks-step';
import { LaunchStep } from './launch-step';
import { ScalesStep } from './scales-step';
import type { GuideEditor } from './types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The setup to show; null while it is being fetched. */
    setup: KpiSetupPageProps | null;
    /** Fresh data is on its way after a change. */
    refreshing?: boolean;
    /** Where to open; the first unfinished step when not given. */
    initialStep?: GuideStepKey;
    /** On Performance Management: launch the cycle in place. */
    onLaunch?: () => void;
    /** Elsewhere: where appraising happens. */
    launchHref?: string;
    /** A link to the full configuration screen, when not already on it. */
    fullScreenHref?: string;
};

const ORDER: GuideStepKey[] = [...SETUP_STEPS.map((s) => s.key), 'launch'];

/**
 * The guided performance setup (ADR 0110): rating scales → criteria →
 * frameworks → review cycles → start reviewing, in one window that can be
 * opened from Performance Management or Company Setup. Each step shows what the
 * company has, what it can take ready-made in a click, and the full editor for
 * writing its own — hosted in the panel, never as a second dialog. Steps can be
 * taken in any order; the rail says which are done.
 */
export function SetupGuideModal({ open, onOpenChange, ...props }: Props) {
    return (
        <Modal open={open} onOpenChange={onOpenChange}>
            <ModalContent
                size="3xl"
                className="sm:h-[min(56rem,calc(100dvh-4rem))]"
            >
                {open && (
                    <GuideBody {...props} onClose={() => onOpenChange(false)} />
                )}
            </ModalContent>
        </Modal>
    );
}

function GuideBody({
    setup,
    refreshing = false,
    initialStep,
    onLaunch,
    launchHref,
    fullScreenHref,
    onClose,
}: Omit<Props, 'open' | 'onOpenChange'> & { onClose: () => void }) {
    const [step, setStep] = useState<GuideStepKey | null>(initialStep ?? null);
    const [editor, setEditor] = useState<GuideEditor | null>(null);

    const progress = setup ? setupProgress(setup) : null;

    // Settle on the first unfinished step once, when the setup first arrives —
    // not on every change, or finishing a step would whisk HR away from it.
    if (step === null && progress) {
        setStep(firstOpenStep(progress));
    }

    const current = step ?? 'scales';
    const index = ORDER.indexOf(current);
    const meta =
        current === 'launch'
            ? LAUNCH_STEP
            : SETUP_STEPS.find((s) => s.key === current)!;
    const StepIcon = meta.icon;
    const canManage = setup?.can.manage ?? false;

    const goTo = (key: GuideStepKey) => {
        setEditor(null);
        setStep(key);
    };

    const next = ORDER[index + 1];
    const previous = ORDER[index - 1];
    const done = progress ? stepsDone(progress) : 0;

    return (
        <>
            <ModalHeader
                icon={
                    <ModalIcon>
                        <ClipboardCheck />
                    </ModalIcon>
                }
                title="Set up performance reviews"
                description="Take what’s ready-made or write your own — every choice can be changed later."
                meta={
                    progress && (
                        <>
                            <span className="flex h-1.5 w-28 overflow-hidden rounded-full bg-muted">
                                <span
                                    className="h-full rounded-full bg-[#0ABFBF] transition-all"
                                    style={{ width: `${(done / 4) * 100}%` }}
                                />
                            </span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {done} of 4 ready
                            </span>
                            {refreshing && (
                                <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                    <Spinner className="size-3" />
                                    Updating
                                </span>
                            )}
                            {setup && !canManage && (
                                <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                    <Eye className="size-3.5" />
                                    View only
                                </span>
                            )}
                        </>
                    )
                }
            />

            <div className="flex min-h-0 flex-1">
                {/* ── The rail ─────────────────────────────────────────── */}
                <nav
                    aria-label="Setup steps"
                    className="hidden w-64 shrink-0 flex-col gap-1 border-r border-border bg-muted/30 p-3 md:flex"
                >
                    {SETUP_STEPS.map((s, i) => (
                        <RailItem
                            key={s.key}
                            number={i + 1}
                            label={s.label}
                            status={progress?.[s.key] ?? null}
                            active={current === s.key}
                            onClick={() => goTo(s.key)}
                        />
                    ))}
                    <div className="my-1 border-t border-border" />
                    <RailItem
                        number={5}
                        label={LAUNCH_STEP.label}
                        status={
                            progress
                                ? {
                                      done: done === 4,
                                      count: 0,
                                      summary:
                                          done === 4
                                              ? 'Ready to launch'
                                              : `${4 - done} step${4 - done === 1 ? '' : 's'} to go`,
                                  }
                                : null
                        }
                        active={current === 'launch'}
                        onClick={() => goTo('launch')}
                    />

                    {fullScreenHref && (
                        <Link
                            href={fullScreenHref}
                            className="mt-auto flex items-center gap-1.5 rounded-md px-2 py-1.5 text-xs text-muted-foreground hover:bg-background hover:text-foreground"
                        >
                            <ExternalLink className="size-3.5" />
                            Open the full settings screen
                        </Link>
                    )}
                </nav>

                {/* ── The panel ────────────────────────────────────────── */}
                <div className="flex min-w-0 flex-1 flex-col">
                    {/* Phones: the steps as a strip. */}
                    <div className="flex shrink-0 gap-1.5 overflow-x-auto border-b border-border px-4 py-2.5 md:hidden">
                        {ORDER.map((key, i) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => goTo(key)}
                                className={cn(
                                    'flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium',
                                    current === key
                                        ? 'border-[#0F2044] bg-[#0F2044] text-white'
                                        : 'border-border text-muted-foreground',
                                )}
                            >
                                {key !== 'launch' && progress?.[key].done ? (
                                    <Check className="size-3" />
                                ) : (
                                    <span className="tabular-nums">
                                        {i + 1}
                                    </span>
                                )}
                                {key === 'launch'
                                    ? 'Start'
                                    : SETUP_STEPS[i].label}
                            </button>
                        ))}
                    </div>

                    {!setup || !progress ? (
                        <ModalBody className="flex items-center justify-center">
                            <span className="flex items-center gap-2 text-sm text-muted-foreground">
                                <Spinner />
                                Loading your setup…
                            </span>
                        </ModalBody>
                    ) : editor ? (
                        <EditorPanel
                            editor={editor}
                            setup={setup}
                            stepLabel={meta.label}
                            onClose={() => setEditor(null)}
                        />
                    ) : (
                        <>
                            <ModalBody>
                                <header className="mb-6 flex items-start gap-3">
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#0ABFBF]/10 text-[#0a8b91] dark:text-[#3fd6d6]">
                                        <StepIcon className="size-5" />
                                    </span>
                                    <div className="min-w-0">
                                        <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                                            Step {index + 1} · {meta.label}
                                        </p>
                                        <h2 className="text-lg font-semibold tracking-tight">
                                            {meta.question}
                                        </h2>
                                        <p className="mt-0.5 max-w-2xl text-sm text-muted-foreground">
                                            {meta.explainer}
                                        </p>
                                    </div>
                                </header>

                                <StepContent
                                    step={current}
                                    setup={setup}
                                    canManage={canManage}
                                    progress={progress}
                                    onEdit={setEditor}
                                    onGoTo={goTo}
                                    onLaunch={
                                        onLaunch
                                            ? () => {
                                                  onClose();
                                                  onLaunch();
                                              }
                                            : undefined
                                    }
                                    launchHref={launchHref}
                                />
                            </ModalBody>

                            <ModalFooter className="justify-between">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() =>
                                        previous ? goTo(previous) : onClose()
                                    }
                                >
                                    <ArrowLeft className="size-4" />
                                    {previous ? 'Back' : 'Close'}
                                </Button>
                                {next ? (
                                    <Button
                                        type="button"
                                        variant={
                                            current !== 'launch' &&
                                            progress[current as SetupStepKey]
                                                .done
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() => goTo(next)}
                                    >
                                        {current !== 'launch' &&
                                        !progress[current as SetupStepKey].done
                                            ? 'Skip for now'
                                            : `Next: ${next === 'launch' ? LAUNCH_STEP.label : SETUP_STEPS[index + 1].label}`}
                                        <ArrowRight className="size-4" />
                                    </Button>
                                ) : (
                                    <Button type="button" onClick={onClose}>
                                        Done
                                    </Button>
                                )}
                            </ModalFooter>
                        </>
                    )}
                </div>
            </div>
        </>
    );
}

function RailItem({
    number,
    label,
    status,
    active,
    onClick,
}: {
    number: number;
    label: string;
    status: StepStatus | null;
    active: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-current={active ? 'step' : undefined}
            className={cn(
                'flex items-start gap-2.5 rounded-lg px-2.5 py-2 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                active
                    ? 'bg-background shadow-sm ring-1 ring-border'
                    : 'hover:bg-background/70',
            )}
        >
            <span
                className={cn(
                    'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold tabular-nums',
                    status?.done
                        ? 'bg-emerald-500 text-white'
                        : active
                          ? 'bg-[#0F2044] text-white'
                          : 'bg-background text-muted-foreground ring-1 ring-border',
                )}
            >
                {status?.done ? <Check className="size-3.5" /> : number}
            </span>
            <span className="min-w-0">
                <span
                    className={cn(
                        'block text-sm font-medium',
                        !active && 'text-foreground/90',
                    )}
                >
                    {label}
                </span>
                <span className="block truncate text-[11px] text-muted-foreground">
                    {status?.summary ?? '…'}
                </span>
            </span>
        </button>
    );
}

function StepContent({
    step,
    setup,
    canManage,
    progress,
    onEdit,
    onGoTo,
    onLaunch,
    launchHref,
}: {
    step: GuideStepKey;
    setup: KpiSetupPageProps;
    canManage: boolean;
    progress: Record<SetupStepKey, StepStatus>;
    onEdit: (editor: GuideEditor) => void;
    onGoTo: (step: SetupStepKey) => void;
    onLaunch?: () => void;
    launchHref?: string;
}) {
    const props = { setup, canManage, onEdit };

    switch (step) {
        case 'scales':
            return <ScalesStep {...props} />;
        case 'criteria':
            return <CriteriaStep {...props} />;
        case 'frameworks':
            return <FrameworksStep {...props} />;
        case 'cycles':
            return <CyclesStep {...props} />;
        default:
            return (
                <LaunchStep
                    progress={progress}
                    onGoTo={onGoTo}
                    onLaunch={onLaunch}
                    launchHref={launchHref}
                />
            );
    }
}

/**
 * One of Company Setup's editors, in place of the step: a scale, a criterion, a
 * framework or a cycle. Saving or going back returns to the step.
 */
function EditorPanel({
    editor,
    setup,
    stepLabel,
    onClose,
}: {
    editor: GuideEditor;
    setup: KpiSetupPageProps;
    stepLabel: string;
    onClose: () => void;
}) {
    const title = {
        scale:
            editor.kind === 'scale' && editor.scale
                ? 'Edit scale'
                : 'New rating scale',
        criterion:
            editor.kind === 'criterion' && editor.criterion
                ? 'Edit criterion'
                : 'New criterion',
        framework:
            editor.kind === 'framework' && editor.template
                ? 'Edit framework'
                : 'New framework',
        period:
            editor.kind === 'period' && editor.period
                ? 'Edit review cycle'
                : 'New review cycle',
    }[editor.kind];

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <div className="flex shrink-0 items-center gap-2 border-b border-border px-5 py-2.5 text-sm sm:px-6">
                <button
                    type="button"
                    onClick={onClose}
                    className="flex items-center gap-1 rounded-md text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <ArrowLeft className="size-4" />
                    {stepLabel}
                </button>
                <span className="text-muted-foreground/50">/</span>
                <span className="font-medium">{title}</span>
            </div>

            {editor.kind === 'scale' && (
                <RatingScaleForm
                    scale={editor.scale}
                    onDone={onClose}
                    onCancel={onClose}
                />
            )}
            {editor.kind === 'criterion' && (
                <CriterionForm
                    criterion={editor.criterion}
                    scales={setup.scales}
                    onDone={onClose}
                    onCancel={onClose}
                />
            )}
            {editor.kind === 'framework' && (
                <FrameworkForm
                    template={editor.template}
                    scales={setup.scales}
                    criteria={setup.criteria}
                    audiences={setup.audiences}
                    tones={setup.tones}
                    defaultBands={setup.defaultBands}
                    onDone={onClose}
                    onCancel={onClose}
                />
            )}
            {editor.kind === 'period' && (
                <PeriodForm
                    period={editor.period}
                    initial={editor.initial}
                    onDone={onClose}
                    onCancel={onClose}
                />
            )}
        </div>
    );
}
