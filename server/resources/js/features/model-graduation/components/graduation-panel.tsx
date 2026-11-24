import { GraduationCap } from 'lucide-react';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';
import { MODEL_COPY } from '../constants';
import type { Graduation, ModelKey } from '../types';
import { useGraduation } from '../use-graduation';
import type { PendingSwitch } from '../use-graduation';
import { GraduationDialog, landingTab } from './graduation-dialog';
import type { GraduationView } from './graduation-dialog';
import {
    canAct,
    decisionWaits,
    StagePill,
    stageLine,
} from './graduation-summary';

/**
 * Where a predictive page's results come from — model graduation (ADR 0046) — in one
 * strip: whose model is in use, what is next, and the way to the whole story. It sits
 * at the foot of the page, since the people come first, and moves to the top only
 * when a decision is waiting (ADR 0108).
 *
 * Every figure is counted from the organisation's own records on the server.
 */
export function GraduationStrip({
    graduation,
    canManage,
    onOpen,
}: {
    graduation: Graduation;
    canManage: boolean;
    onOpen: (view: GraduationView) => void;
}) {
    const waiting = decisionWaits(graduation);

    return (
        <section
            aria-label="Model graduation"
            className={cn(
                'flex flex-col gap-3 rounded-xl border px-4 py-3 sm:flex-row sm:items-center',
                waiting
                    ? 'border-[#0ABFBF]/50 bg-[#0ABFBF]/6'
                    : 'border-sidebar-border/70 dark:border-sidebar-border',
            )}
        >
            <GraduationCap
                aria-hidden
                className="hidden size-5 shrink-0 text-muted-foreground sm:block"
            />
            <div className="min-w-0 flex-1">
                <h2 className="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-sm font-semibold">
                    Where these results come from
                    <StagePill graduation={graduation} />
                </h2>
                <p className="mt-1 text-sm leading-relaxed text-foreground/75">
                    {stageLine(graduation)}
                </p>
            </div>

            <Button
                size="sm"
                variant={waiting ? 'default' : 'outline'}
                className="shrink-0 self-start sm:self-center"
                onClick={() =>
                    onOpen({ tab: landingTab(graduation), requirement: null })
                }
            >
                {stripAction(graduation, canManage)}
            </Button>
        </section>
    );
}

/**
 * The modal behind the strip and the confirmation each decision goes through. Kept
 * apart from the strip, which can move between the top and foot of the page as a
 * decision comes due, so an open modal outlives the move.
 */
export function GraduationDialogs({
    graduation,
    canManage,
    view,
    onView,
}: {
    graduation: Graduation;
    canManage: boolean;
    view: GraduationView | null;
    onView: (view: GraduationView | null) => void;
}) {
    const actions = useGraduation(graduation.model);
    const copy = MODEL_COPY[graduation.model];

    return (
        <>
            <GraduationDialog
                graduation={graduation}
                canManage={canManage}
                view={view}
                onView={onView}
                onClose={() => onView(null)}
                training={actions.training}
                onTrain={actions.train}
                onActivate={actions.askToActivate}
                onDismiss={actions.askToDismiss}
                onRevert={actions.askToRevert}
            />

            <ConfirmDialog
                open={actions.confirming}
                onOpenChange={(isOpen) => !isOpen && actions.cancel()}
                {...confirmation(
                    actions.pending,
                    graduation,
                    copy.scores,
                    <Acknowledgement
                        model={graduation.model}
                        checked={actions.acknowledged}
                        onChange={actions.setAcknowledged}
                    />,
                )}
                processing={actions.switching}
                confirmDisabled={!actions.canConfirm}
                onConfirm={actions.confirm}
            />
        </>
    );
}

/**
 * The confirmation for each decision, in the reader's terms. Using a model that did
 * not pass its check says so plainly and asks for an acknowledgement (ADR 0107).
 */
function confirmation(
    pending: PendingSwitch,
    graduation: Graduation,
    scores: string,
    acknowledgement: ReactNode,
): { title: string; description: ReactNode; confirmLabel: string } {
    const current = graduation.active
        ? 'your model in use'
        : 'the general model';

    if (pending?.kind === 'revert') {
        return {
            title: 'Switch back to the general model?',
            description: `From the next run, the ${scores} on this page come from the general model again. Your model stays on record, but using your own history again means training a new one.`,
            confirmLabel: 'Switch back',
        };
    }

    if (pending?.kind === 'dismiss') {
        return {
            title: `Keep ${current}?`,
            description: `Nothing changes: the ${scores} on this page keep coming from ${current}. The new model is set aside. To try again, train a new one once you have more records.`,
            confirmLabel: `Keep ${current}`,
        };
    }

    if (pending?.kind === 'activate' && !pending.passed) {
        return {
            title: 'Use a model that didn’t pass its check?',
            description: (
                <div className="flex flex-col gap-3">
                    <p>
                        When it was tested on your own people, this model was
                        not clearly better than {current}. Its {scores} can look
                        just as sure while being wrong more often. You can
                        switch back at any time.
                    </p>
                    {acknowledgement}
                </div>
            ),
            confirmLabel: 'Use it anyway',
        };
    }

    return {
        title: 'Switch to your own model?',
        description: `From the next run, the ${scores} on this page come from the model that learned from your records. You can switch back at any time.`,
        confirmLabel: 'Switch to our model',
    };
}

/** The tick that switching to a model that did not pass its check needs. */
function Acknowledgement({
    model,
    checked,
    onChange,
}: {
    model: ModelKey;
    checked: boolean;
    onChange: (checked: boolean) => void;
}) {
    const id = useId();

    return (
        <label
            htmlFor={id}
            className="flex cursor-pointer items-start gap-2.5 rounded-lg border border-amber-500/30 bg-amber-500/6 px-3 py-2.5 text-sm text-foreground"
        >
            <Checkbox
                id={id}
                checked={checked}
                onCheckedChange={(value) => onChange(value === true)}
                className="mt-0.5"
            />
            <span>
                I understand it didn’t pass its check, and I want{' '}
                {MODEL_COPY[model].page} to use it anyway.
            </span>
        </label>
    );
}

/** What the strip's button offers, in the reader's terms. */
function stripAction(graduation: Graduation, canManage: boolean): string {
    if (decisionWaits(graduation)) {
        return 'Review and decide';
    }

    if (graduation.stage === 'graduated') {
        return 'See your model';
    }

    return canAct(graduation) && canManage
        ? 'Train your own model'
        : 'See what’s needed';
}
