import { CalendarPlus, Pencil, PlayCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { PeriodStatusBadge } from '@/features/performance/components/status-badge';
import { formatDate } from '@/features/performance/constants';
import { kpiConfigRoutes } from '../../routes';
import { suggestedCycles } from '../../setup-steps';
import { CreateTile, EmptyNote, Group } from './parts';
import type { StepProps } from './types';
import { useQuickAction } from './use-quick-action';

/**
 * Step 4 — when reviews happen. The company's cycles, with a draft opened in
 * one click; and the current quarter, half and year offered ready-dated, so a
 * first cycle is two clicks rather than a calendar exercise.
 */
export function CyclesStep({ setup, canManage, onEdit }: StepProps) {
    const { busy, run } = useQuickAction();
    const taken = new Set(setup.periods.map((p) => p.name.toLowerCase()));
    const suggestions = suggestedCycles().filter(
        (cycle) => !taken.has(cycle.name.toLowerCase()),
    );

    return (
        <div className="space-y-8">
            <Group
                title="Your review cycles"
                hint="Appraisals are opened inside a cycle, and only while it is open."
            >
                {setup.periods.length === 0 ? (
                    <EmptyNote>
                        No review cycles yet. Pick one of the suggestions below
                        — it opens straight away.
                    </EmptyNote>
                ) : (
                    <ul className="divide-y divide-border overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border">
                        {setup.periods.map((period) => (
                            <li
                                key={period.id}
                                className="flex flex-wrap items-center gap-3 px-3.5 py-2.5"
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="text-sm font-medium">
                                            {period.name}
                                        </p>
                                        <PeriodStatusBadge
                                            status={period.status}
                                        />
                                    </div>
                                    <p className="mt-0.5 text-xs text-muted-foreground tabular-nums">
                                        {formatDate(period.start_date)} –{' '}
                                        {formatDate(period.end_date)} ·{' '}
                                        {period.evaluations_count}{' '}
                                        {period.evaluations_count === 1
                                            ? 'appraisal'
                                            : 'appraisals'}
                                    </p>
                                </div>
                                {canManage && period.status === 'draft' && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="h-8"
                                        disabled={busy !== null}
                                        onClick={() =>
                                            run(
                                                period.hashid,
                                                kpiConfigRoutes.periods.update(
                                                    period.hashid,
                                                ),
                                                {
                                                    name: period.name,
                                                    start_date:
                                                        period.start_date,
                                                    end_date: period.end_date,
                                                    status: 'open',
                                                },
                                            )
                                        }
                                    >
                                        {busy === period.hashid ? (
                                            <Spinner />
                                        ) : (
                                            <PlayCircle className="size-4" />
                                        )}
                                        Open it
                                    </Button>
                                )}
                                {canManage && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        aria-label={`Edit ${period.name}`}
                                        onClick={() =>
                                            onEdit({ kind: 'period', period })
                                        }
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </Group>

            {canManage && (
                <Group
                    tone="library"
                    title="Start a cycle"
                    hint="Dated for you from today. It opens as soon as you save, and you can rename it first."
                >
                    <div className="grid gap-3 sm:grid-cols-3">
                        {suggestions.map((cycle) => (
                            <button
                                key={cycle.key}
                                type="button"
                                onClick={() =>
                                    onEdit({
                                        kind: 'period',
                                        period: null,
                                        initial: {
                                            name: cycle.name,
                                            start_date: cycle.start_date,
                                            end_date: cycle.end_date,
                                            status: 'open',
                                        },
                                    })
                                }
                                className="flex flex-col items-start gap-1.5 rounded-xl border border-sidebar-border/70 bg-card p-3.5 text-left transition-colors hover:border-[#0ABFBF]/50 hover:bg-[#0ABFBF]/[0.04] focus-visible:ring-2 focus-visible:ring-[#0ABFBF]/40 focus-visible:outline-none dark:border-sidebar-border"
                            >
                                <span className="flex size-8 items-center justify-center rounded-lg bg-[#0ABFBF]/10 text-[#0a8b91] dark:text-[#3fd6d6]">
                                    <CalendarPlus className="size-4" />
                                </span>
                                <span className="text-sm font-semibold">
                                    {cycle.name}
                                </span>
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {formatDate(cycle.start_date)} –{' '}
                                    {formatDate(cycle.end_date)}
                                </span>
                                <span className="text-[11px] text-muted-foreground/80">
                                    {cycle.hint}
                                </span>
                            </button>
                        ))}
                    </div>
                    <CreateTile
                        title="Choose your own dates"
                        description="Any window — a probation review, a project, a fiscal year."
                        onClick={() =>
                            onEdit({
                                kind: 'period',
                                period: null,
                                initial: { status: 'open' },
                            })
                        }
                    />
                </Group>
            )}
        </div>
    );
}
