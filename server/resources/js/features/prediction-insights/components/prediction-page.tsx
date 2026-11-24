import { Link } from '@inertiajs/react';
import { BarChart3, MoreHorizontal, Sparkles, Trash2 } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { PageBody, PageHeader, SearchInput } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import type { GraduationView } from '@/features/model-graduation/components/graduation-dialog';
import {
    GraduationDialogs,
    GraduationStrip,
} from '@/features/model-graduation/components/graduation-panel';
import { decisionWaits } from '@/features/model-graduation/components/graduation-summary';
import { ScoredBy } from '@/features/model-graduation/components/scored-by';
import type { Graduation } from '@/features/model-graduation/types';
import { count, formatRelative } from '../lib';
import { GroupTiles, PeopleGroups } from './people-groups';
import type { GroupCopy, GroupedPerson } from './people-groups';
import { ServiceBanner } from './service-banner';

type Handlers = { onStart?: () => void; onFinish?: () => void };

/**
 * A predictive page (ADR 0108), the same for all three surfaces and in the order it
 * is read: the question it answers, how many people are in each group and what that
 * asks of the reader, then the people, each with one plain sentence. Where the
 * results come from — model graduation — waits at the foot of the page, unless a
 * decision about it is due.
 */
export function PredictionPage<K extends string>({
    title,
    icon: Icon,
    description,
    noun,
    done,
    reportHref,
    helpHref,
    run,
    runs,
    connected,
    canManage,
    graduation,
    groups,
    people,
    onOpen,
    onRun,
    onViewRun,
    onDeleteRun,
    aside,
    emptyText,
    reminder,
    footer,
}: {
    title: string;
    icon: LucideIcon;
    /** The question the page answers, in a sentence. */
    description: string;
    /** What a run gives: "assessment" or "forecast". */
    noun: string;
    /** What was done to the people in it: "assessed" or "forecast". */
    done: string;
    reportHref: string;
    helpHref: string;
    run: {
        hashid: string;
        created_at: string | null;
        generated_by?: string | null;
        scored_by: 'own' | 'general';
        employees_scored: number;
    } | null;
    /** Every run, newest first. */
    runs: { hashid: string; created_at: string | null }[];
    connected: boolean;
    canManage: boolean;
    graduation: Graduation;
    groups: readonly GroupCopy<K>[];
    people: GroupedPerson<K>[];
    onOpen: (id: number) => void;
    onRun: (handlers: Handlers) => void;
    onViewRun: (hashid: string) => void;
    onDeleteRun: (hashid: string, handlers: Handlers) => void;
    /** Beside the date (the period a forecast is for). */
    aside?: ReactNode;
    /** What the first run would give. */
    emptyText: string;
    /** The one thing to keep in mind about these results. */
    reminder: string;
    /** After the people: who was left out, how earlier results did. */
    footer?: ReactNode;
}) {
    const [processing, setProcessing] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const [search, setSearch] = useState('');
    const [selected, setSelected] = useState<K | null>(null);
    const [graduationView, setGraduationView] = useState<GraduationView | null>(
        null,
    );

    const matching = useMemo(() => {
        const needle = search.trim().toLowerCase();

        return needle === ''
            ? people
            : people.filter((p) =>
                  p.employee?.full_name.toLowerCase().includes(needle),
              );
    }, [people, search]);

    const start = () =>
        onRun({
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
        });

    const remove = () =>
        run &&
        onDeleteRun(run.hashid, {
            onStart: () => setDeleting(true),
            onFinish: () => {
                setDeleting(false);
                setConfirming(false);
            },
        });

    const latest = runs[0]?.hashid ?? null;
    const older = run !== null && latest !== null && run.hashid !== latest;
    const strip = (
        <GraduationStrip
            graduation={graduation}
            canManage={canManage}
            onOpen={setGraduationView}
        />
    );
    const due = decisionWaits(graduation);

    return (
        <PageBody>
            <PageHeader
                title={title}
                description={<p className="max-w-2xl">{description}</p>}
                actions={
                    canManage &&
                    run && (
                        <Button
                            size="sm"
                            onClick={start}
                            disabled={processing || !connected}
                        >
                            {processing ? (
                                <Spinner />
                            ) : (
                                <Sparkles className="size-4" />
                            )}
                            {processing ? 'Working on it…' : `Run ${noun}`}
                        </Button>
                    )
                }
            />

            <ServiceBanner connected={connected} noun={noun} />

            {due && strip}

            {!run ? (
                <EmptyState
                    icon={Icon}
                    noun={noun}
                    text={
                        canManage
                            ? emptyText
                            : `No ${noun} has been run yet. Someone who manages this page can run the first one.`
                    }
                    canManage={canManage}
                    connected={connected}
                    processing={processing}
                    onRun={start}
                />
            ) : (
                <>
                    {older && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-2.5 text-sm">
                            <p>
                                You are looking at older results, from{' '}
                                {formatRelative(run.created_at)}.
                            </p>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => onViewRun(latest)}
                            >
                                Back to the latest
                            </Button>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-sm text-muted-foreground">
                        <p>
                            {count(run.employees_scored, 'person', 'people')}{' '}
                            {done} {formatRelative(run.created_at)}
                            {run.generated_by ? ` by ${run.generated_by}` : ''}
                            {aside}
                            <ScoredBy
                                scoredBy={run.scored_by}
                                stage={graduation.stage}
                            />
                        </p>
                        <div className="flex items-center gap-1">
                            {runs.length > 1 && (
                                <Select
                                    value={run.hashid}
                                    onValueChange={onViewRun}
                                >
                                    <SelectTrigger
                                        className="h-8 w-48 text-sm"
                                        aria-label="Which results to show"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {runs.map((r) => (
                                            <SelectItem
                                                key={r.hashid}
                                                value={r.hashid}
                                            >
                                                {r.hashid === latest
                                                    ? 'Latest results'
                                                    : formatRelative(
                                                          r.created_at,
                                                      )}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                            <Button
                                size="sm"
                                variant="ghost"
                                className="h-8"
                                asChild
                            >
                                <Link href={reportHref}>
                                    <BarChart3 className="size-4" />
                                    Full report
                                </Link>
                            </Button>
                            {canManage && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            className="size-8"
                                            aria-label="More actions"
                                        >
                                            <MoreHorizontal className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() => setConfirming(true)}
                                        >
                                            <Trash2 className="size-4" />
                                            Delete these results
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </div>
                    </div>

                    <GroupTiles
                        groups={groups}
                        people={people}
                        selected={selected}
                        onSelect={setSelected}
                    />

                    <SearchInput
                        value={search}
                        onSearch={setSearch}
                        placeholder="Find someone…"
                        label="Find someone by name"
                        delay={0}
                    />

                    <PeopleGroups
                        groups={groups}
                        people={matching}
                        selected={selected}
                        searching={search.trim() !== ''}
                        onOpen={onOpen}
                    />

                    <p className="text-sm text-muted-foreground">
                        {reminder}{' '}
                        <Link
                            href={helpHref}
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            How to read this page
                        </Link>
                    </p>

                    {footer}
                </>
            )}

            {!due && strip}

            <GraduationDialogs
                graduation={graduation}
                canManage={canManage}
                view={graduationView}
                onView={setGraduationView}
            />

            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Delete these results?"
                description={
                    run
                        ? `The ${noun} from ${formatRelative(run.created_at)} will be deleted for everyone. The records it was read from stay as they are.`
                        : ''
                }
                confirmLabel="Delete results"
                destructive
                processing={deleting}
                onConfirm={remove}
            />
        </PageBody>
    );
}

function EmptyState({
    icon: Icon,
    noun,
    text,
    canManage,
    connected,
    processing,
    onRun,
}: {
    icon: LucideIcon;
    noun: string;
    text: string;
    canManage: boolean;
    connected: boolean;
    processing: boolean;
    onRun: () => void;
}) {
    return (
        <div className="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-sidebar-border/70 bg-card/50 px-6 py-16 text-center dark:border-sidebar-border">
            <span className="flex size-12 items-center justify-center rounded-full bg-[#0ABFBF]/10 text-[#08767c] dark:text-[#0ABFBF]">
                <Icon className="size-6" />
            </span>
            <p className="text-sm font-medium">No results yet</p>
            <p className="max-w-md text-sm text-muted-foreground">{text}</p>
            {canManage && (
                <Button
                    className="mt-1"
                    onClick={onRun}
                    disabled={processing || !connected}
                >
                    {processing ? <Spinner /> : <Sparkles className="size-4" />}
                    {processing ? 'Working on it…' : `Run the first ${noun}`}
                </Button>
            )}
        </div>
    );
}
