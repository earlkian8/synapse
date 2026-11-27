import { Link } from '@inertiajs/react';
import { ArrowRight, Check, Circle, Rocket } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { SETUP_STEPS } from '../../setup-steps';
import type { SetupStepKey, StepStatus } from '../../setup-steps';

type Props = {
    progress: Record<SetupStepKey, StepStatus>;
    onGoTo: (step: SetupStepKey) => void;
    /** On Performance Management: hand over to the launch, in place. */
    onLaunch?: () => void;
    /** Elsewhere: where appraising happens. */
    launchHref?: string;
};

/**
 * The hand-over — what is in place, what is still missing (each a click away),
 * and, once nothing is, the way into appraising.
 */
export function LaunchStep({ progress, onGoTo, onLaunch, launchHref }: Props) {
    const ready = SETUP_STEPS.every((step) => progress[step.key].done);

    return (
        <div className="space-y-6">
            <ol className="divide-y divide-border overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border">
                {SETUP_STEPS.map((step, index) => {
                    const status = progress[step.key];
                    const Icon = step.icon;

                    return (
                        <li
                            key={step.key}
                            className="flex items-center gap-3 px-4 py-3"
                        >
                            <span
                                className={cn(
                                    'flex size-7 shrink-0 items-center justify-center rounded-full',
                                    status.done
                                        ? 'bg-emerald-500 text-white'
                                        : 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-400',
                                )}
                            >
                                {status.done ? (
                                    <Check className="size-4" />
                                ) : (
                                    <Circle className="size-3.5" />
                                )}
                            </span>
                            <Icon className="size-4 shrink-0 text-muted-foreground" />
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-medium">
                                    {index + 1}. {step.label}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {status.summary}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant={status.done ? 'ghost' : 'outline'}
                                size="sm"
                                onClick={() => onGoTo(step.key)}
                            >
                                {status.done ? 'Review' : 'Finish this'}
                            </Button>
                        </li>
                    );
                })}
            </ol>

            {ready ? (
                <div className="flex flex-col gap-4 rounded-2xl border border-[#0ABFBF]/30 bg-gradient-to-br from-[#0ABFBF]/10 via-transparent to-[#0F2044]/5 p-5 sm:flex-row sm:items-center">
                    <span className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-[#0F2044] text-white">
                        <Rocket className="size-6" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="text-base font-semibold tracking-tight">
                            You’re ready to review
                        </p>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Launching the cycle opens an appraisal for everyone
                            it covers, each on the framework that fits them.
                            Re-running it later only adds people who joined.
                        </p>
                    </div>
                    {onLaunch ? (
                        <Button onClick={onLaunch} className="shrink-0">
                            <Rocket className="size-4" />
                            Launch the cycle
                        </Button>
                    ) : (
                        launchHref && (
                            <Button asChild className="shrink-0">
                                <Link href={launchHref}>
                                    Go to Performance Management
                                    <ArrowRight className="size-4" />
                                </Link>
                            </Button>
                        )
                    )}
                </div>
            ) : (
                <p className="rounded-xl border border-dashed border-amber-300/70 bg-amber-50/60 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/5 dark:text-amber-300">
                    Finish the steps marked above and appraisals can begin.
                    Nothing here is final — every choice can be changed later.
                </p>
            )}
        </div>
    );
}
