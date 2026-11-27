import { Head, router, usePage } from '@inertiajs/react';
import {
    ArrowUpDown,
    BriefcaseBusiness,
    Download,
    KanbanSquare,
    Plus,
    Table2,
    Users2,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import {
    FilterSelect,
    HeaderIcon,
    ListToolbar,
    PageBody,
    PageHeader,
    SearchInput,
    TablePagination,
    useClientPagination,
} from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    CandidateEmailContext,
    defaultLostStage,
    emailBlocker,
    wonStage,
} from '@/features/recruitment/candidate-email';
import type { CandidateEmailing } from '@/features/recruitment/candidate-email';
import { AddCandidateDialog } from '@/features/recruitment/components/add-candidate-dialog';
import { ApplicationDetailDialog } from '@/features/recruitment/components/application-detail-dialog';
import { ConfirmDialog } from '@/features/recruitment/components/confirm-dialog';
import { PipelineBoard } from '@/features/recruitment/components/pipeline-board';
import { PipelineInsights } from '@/features/recruitment/components/pipeline-insights';
import { PipelineTable } from '@/features/recruitment/components/pipeline-table';
import { PostingDeadline } from '@/features/recruitment/components/posting-deadline';
import { PostingStatusBadge } from '@/features/recruitment/components/posting-status-badge';
import { TYPE_LABELS } from '@/features/recruitment/constants';
import { usePipelineView } from '@/features/recruitment/hooks/use-pipeline-view';
import { recruitmentRoutes } from '@/features/recruitment/routes';
import type {
    Application,
    PipelinePageProps,
    PipelineSort,
    PipelineStage,
    PipelineView,
} from '@/features/recruitment/types';
import { useLinkedRecord } from '@/hooks/use-linked-record';

const SORT_OPTIONS: { value: PipelineSort; label: string }[] = [
    { value: 'default', label: 'Best match' },
    { value: 'fit', label: 'Highest fit' },
    { value: 'rating', label: 'Highest rating' },
    { value: 'recent', label: 'Newest first' },
    { value: 'oldest', label: 'Oldest first' },
    { value: 'name', label: 'Name (A–Z)' },
];

type ConfirmConfig = {
    title: string;
    description: ReactNode;
    confirmLabel: string;
    destructive?: boolean;
    /** Tags the hire action so its invitation toggle can be rendered. */
    kind?: 'hire';
    /**
     * The candidate's address when this action would email them (ADR 0109),
     * so the dialog can offer to hold the email back; null when it won't.
     */
    emailTo?: string | null;
    run: () => void;
};

/**
 * Recruitment, second level: one posting's candidates — as a table by default,
 * or as the Kanban board — with decision support for the stage in focus. A
 * candidate opens their application.
 */
export default function RecruitmentPipeline() {
    const { posting, applications, insights, options, can } =
        usePage<PipelinePageProps>().props;
    const { view, changeView } = usePipelineView();

    const stages = useMemo(() => posting.pipeline?.stages ?? [], [posting]);
    const openStages = useMemo(
        () => stages.filter((s) => s.kind === 'open'),
        [stages],
    );

    // Whether moves on this posting email the candidate (ADR 0109), for every
    // control below that moves one.
    const emailing = useMemo<CandidateEmailing>(
        () => ({ enabled: posting.notify_applicants ?? true, stages }),
        [posting, stages],
    );

    // Which stage the decision-support panel (and, in table view, the row
    // filter) is focused on. The board itself always shows every stage at
    // once — that's the point — so this never hides a column.
    const [focus, setFocus] = useState<PipelineStage | 'all'>('all');
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState<PipelineSort>('default');
    const [detailApp, setDetailApp] = useState<Application | null>(null);
    const [detailOpen, setDetailOpen] = useState(false);
    const [addOpen, setAddOpen] = useState(false);
    const [confirm, setConfirm] = useState<ConfirmConfig | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    // Whether hiring should invite the new hire to the app. A ref mirrors the
    // state so the hire request reads the live value, not the value captured
    // when the confirm dialog was opened.
    const [sendInvitation, setSendInvitation] = useState(true);
    const sendInvitationRef = useRef(true);
    const toggleSendInvitation = (value: boolean) => {
        sendInvitationRef.current = value;
        setSendInvitation(value);
    };

    // Whether a confirmed hire or rejection emails the candidate — mirrored in
    // a ref for the same reason.
    const [notifyCandidate, setNotifyCandidate] = useState(true);
    const notifyCandidateRef = useRef(true);
    const toggleNotifyCandidate = (value: boolean) => {
        notifyCandidateRef.current = value;
        setNotifyCandidate(value);
    };

    /** The address this application's move to `stage` would email, if any. */
    const emailTo = (
        application: Application,
        stage: PipelineStage | undefined,
    ): string | null =>
        emailBlocker(emailing, application, stage) === null
            ? (application.applicant?.email ?? null)
            : null;

    // The board always shows every stage; the table (a bulk-scanning view)
    // additionally narrows to the focused stage.
    const scope = useMemo(
        () =>
            view === 'table' && focus !== 'all'
                ? applications.filter((a) => a.stage_id === focus.id)
                : applications,
        [applications, view, focus],
    );

    const visibleApplications = useMemo(() => {
        const term = search.trim().toLowerCase();

        const matched = term
            ? scope.filter((a) => {
                  const applicant = a.applicant;

                  return [
                      applicant?.full_name,
                      applicant?.email,
                      applicant?.headline,
                  ]
                      .filter(Boolean)
                      .some((field) => field!.toLowerCase().includes(term));
              })
            : scope;

        if (sort === 'default') {
            return matched;
        }

        const time = (value: string | null) =>
            value ? new Date(value).getTime() : 0;

        return [...matched].sort((a, b) => {
            switch (sort) {
                case 'fit':
                    return (b.fit?.value ?? -1) - (a.fit?.value ?? -1);
                case 'rating':
                    return (b.rating ?? -1) - (a.rating ?? -1);
                case 'recent':
                    return time(b.applied_at) - time(a.applied_at);
                case 'oldest':
                    return time(a.applied_at) - time(b.applied_at);
                case 'name':
                    return (a.applicant?.full_name ?? '').localeCompare(
                        b.applicant?.full_name ?? '',
                    );
                default:
                    return 0;
            }
        });
    }, [scope, search, sort]);

    // Candidates per stage, for the stage filter's counts.
    const stageCounts = useMemo(() => {
        const counts = new Map<number, number>();

        for (const application of applications) {
            counts.set(
                application.stage_id,
                (counts.get(application.stage_id) ?? 0) + 1,
            );
        }

        return counts;
    }, [applications]);

    // Rows narrowed by search or stage — and, for Reset, a sort chosen too.
    const narrowed = search.trim() !== '' || focus !== 'all';
    const filtered = narrowed || sort !== 'default';

    const page = useClientPagination(
        visibleApplications,
        [search, focus === 'all' ? 'all' : focus.id, sort, view].join('|'),
        25,
    );

    const askConfirm = (config: ConfirmConfig) => {
        setConfirm(config);
        setConfirmOpen(true);
    };

    const withProcessing = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => {
            setProcessing(false);
            setConfirmOpen(false);
        },
    };

    const openDetail = (application: Application) => {
        setDetailApp(application);
        setDetailOpen(true);
    };

    // A link that names an application (global search, ADR 0069) opens it.
    useLinkedRecord(applications, (application) => application.id, openDetail);

    const move = (application: Application, stageId: number, notify = true) =>
        router.patch(
            recruitmentRoutes.applicationStage(application.id),
            { stage_id: stageId, notify_candidate: notify },
            { preserveScroll: true },
        );

    const hire = (application: Application) => {
        toggleSendInvitation(true);
        toggleNotifyCandidate(true);
        askConfirm({
            title: `Hire ${application.applicant?.full_name}?`,
            description:
                'This creates an employee record from the applicant and this posting, copies their résumé into the 201 file, and marks the application hired.',
            confirmLabel: 'Hire & create employee',
            kind: 'hire',
            emailTo: emailTo(application, wonStage(stages)),
            run: () =>
                router.post(
                    recruitmentRoutes.applicationHire(application.id),
                    {
                        send_invitation: sendInvitationRef.current,
                        notify_candidate: notifyCandidateRef.current,
                    },
                    withProcessing,
                ),
        });
    };

    const reject = (application: Application) => {
        toggleNotifyCandidate(true);
        askConfirm({
            title: `Reject ${application.applicant?.full_name}?`,
            description:
                "The candidate will be moved to the pipeline's rejected stage. To record a reason, reject them from their application instead.",
            confirmLabel: 'Reject',
            destructive: true,
            emailTo: emailTo(application, defaultLostStage(stages)),
            run: () =>
                router.patch(
                    recruitmentRoutes.applicationReject(application.id),
                    {
                        reason: null,
                        notify_candidate: notifyCandidateRef.current,
                    },
                    withProcessing,
                ),
        });
    };

    return (
        <CandidateEmailContext value={emailing}>
            <Head title={`${posting.title} — Pipeline`} />

            <PageBody>
                <PageHeader
                    back={{
                        href: recruitmentRoutes.index,
                        label: 'Back to postings',
                    }}
                    leading={
                        <HeaderIcon>
                            <BriefcaseBusiness />
                        </HeaderIcon>
                    }
                    title={posting.title}
                    badges={<PostingStatusBadge status={posting.status} />}
                    description={
                        <>
                            <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span>
                                    {[
                                        posting.department?.name ??
                                            'No department',
                                        TYPE_LABELS[posting.employment_type],
                                        posting.pipeline?.name,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                                <span aria-hidden>·</span>
                                <span className="inline-flex items-center gap-1 tabular-nums">
                                    <Users2 className="size-3.5" />
                                    {posting.hired_count ?? 0}/
                                    {posting.openings} hired
                                </span>
                                {posting.closing_date && (
                                    <>
                                        <span aria-hidden>·</span>
                                        <PostingDeadline posting={posting} />
                                    </>
                                )}
                            </span>
                            {(posting.skills.length > 0 ||
                                posting.preferred_skills.length > 0 ||
                                posting.min_years_experience != null) && (
                                <span className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    {posting.min_years_experience != null && (
                                        <span className="rounded-md bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                                            {posting.min_years_experience}+ yrs
                                        </span>
                                    )}
                                    {posting.skills.map((skill) => (
                                        <span
                                            key={skill}
                                            title="Must-have"
                                            className="rounded-md bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                                        >
                                            {skill}
                                        </span>
                                    ))}
                                    {posting.preferred_skills.map((skill) => (
                                        <span
                                            key={`nice-${skill}`}
                                            title="Nice to have"
                                            className="rounded-md border border-dashed border-border px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                                        >
                                            {skill}
                                        </span>
                                    ))}
                                </span>
                            )}
                        </>
                    }
                    actions={
                        can.create && (
                            <Button size="sm" onClick={() => setAddOpen(true)}>
                                <Plus className="size-4" />
                                Add candidate
                            </Button>
                        )
                    }
                />

                <PipelineInsights insights={insights} stage={focus} />

                <div className="flex flex-col gap-3">
                    <ListToolbar
                        filtered={filtered}
                        onReset={() => {
                            setSearch('');
                            setFocus('all');
                            setSort('default');
                        }}
                        summary={
                            search.trim() !== ''
                                ? `${visibleApplications.length} of ${scope.length} candidates`
                                : `${scope.length} candidate${scope.length === 1 ? '' : 's'}`
                        }
                        actions={
                            <>
                                <ToggleGroup
                                    type="single"
                                    value={view}
                                    onValueChange={(value) =>
                                        value &&
                                        changeView(value as PipelineView)
                                    }
                                    variant="outline"
                                    size="sm"
                                    aria-label="Layout"
                                >
                                    <ToggleGroupItem
                                        value="table"
                                        aria-label="Table view"
                                        className="gap-1.5 px-2.5"
                                    >
                                        <Table2 className="size-4" />
                                        Table
                                    </ToggleGroupItem>
                                    <ToggleGroupItem
                                        value="board"
                                        aria-label="Board view"
                                        className="gap-1.5 px-2.5"
                                    >
                                        <KanbanSquare className="size-4" />
                                        Board
                                    </ToggleGroupItem>
                                </ToggleGroup>
                                {can.export && (
                                    <Button variant="outline" size="sm" asChild>
                                        <a
                                            href={recruitmentRoutes.pipelineExport(
                                                posting.hashid,
                                            )}
                                        >
                                            <Download className="size-4" />
                                            Export
                                        </a>
                                    </Button>
                                )}
                            </>
                        }
                    >
                        <SearchInput
                            value={search}
                            onSearch={setSearch}
                            delay={0}
                            placeholder="Search candidates…"
                            label="Search candidates"
                        />
                        <FilterSelect
                            label={
                                view === 'table'
                                    ? 'Filter by stage'
                                    : 'Focus a stage'
                            }
                            value={focus === 'all' ? 'all' : String(focus.id)}
                            onChange={(value) =>
                                setFocus(
                                    value === 'all'
                                        ? 'all'
                                        : (stages.find(
                                              (s) => String(s.id) === value,
                                          ) ?? 'all'),
                                )
                            }
                            options={[
                                {
                                    value: 'all',
                                    label: `All stages (${applications.length})`,
                                },
                                ...stages.map((s) => ({
                                    value: String(s.id),
                                    label: `${s.name} (${stageCounts.get(s.id) ?? 0})`,
                                })),
                            ]}
                            className="w-48"
                        />
                        <div className="relative">
                            <ArrowUpDown
                                className="pointer-events-none absolute top-1/2 left-3 z-10 size-3.5 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <FilterSelect
                                label="Sort candidates"
                                value={sort}
                                onChange={(value) =>
                                    setSort(value as PipelineSort)
                                }
                                options={SORT_OPTIONS}
                                className="pl-8"
                            />
                        </div>
                    </ListToolbar>

                    {view === 'board' ? (
                        <PipelineBoard
                            stages={stages}
                            applications={visibleApplications}
                            can={can}
                            onOpen={openDetail}
                            onMove={move}
                            onHire={hire}
                            onReject={reject}
                        />
                    ) : (
                        <>
                            <PipelineTable
                                applications={page.rows}
                                openStages={openStages}
                                can={can}
                                filtered={narrowed}
                                onOpen={openDetail}
                                onMove={move}
                                onHire={hire}
                                onReject={reject}
                                onAdd={() => setAddOpen(true)}
                            />
                            <TablePagination
                                meta={page.meta}
                                perPage={page.perPage}
                                onPage={page.setPage}
                                onPerPage={page.setPerPage}
                            />
                        </>
                    )}
                </div>
            </PageBody>

            <AddCandidateDialog
                postingId={posting.hashid}
                salaryPeriod={posting.salary_period}
                options={options}
                open={addOpen}
                onOpenChange={setAddOpen}
            />

            <ApplicationDetailDialog
                application={detailApp}
                open={detailOpen}
                can={can}
                interviewers={options.interviewers}
                openStages={openStages}
                onOpenChange={setDetailOpen}
            />

            {confirm && (
                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title={confirm.title}
                    description={confirm.description}
                    confirmLabel={confirm.confirmLabel}
                    destructive={confirm.destructive}
                    processing={processing}
                    extra={
                        confirm.kind === 'hire' || confirm.emailTo ? (
                            <div className="space-y-2">
                                {confirm.emailTo && (
                                    <label className="flex items-start gap-3 rounded-lg border bg-muted/40 p-3">
                                        <Checkbox
                                            checked={notifyCandidate}
                                            onCheckedChange={(value) =>
                                                toggleNotifyCandidate(
                                                    value === true,
                                                )
                                            }
                                            className="mt-0.5"
                                        />
                                        <span className="min-w-0 space-y-0.5">
                                            <Label className="cursor-pointer">
                                                Email the candidate
                                            </Label>
                                            <span className="block text-xs break-words text-muted-foreground">
                                                {confirm.kind === 'hire'
                                                    ? 'Tells them they were selected for the role.'
                                                    : 'A polite note that you won’t be moving forward — never the reason.'}{' '}
                                                Sent to {confirm.emailTo}.
                                            </span>
                                        </span>
                                    </label>
                                )}
                                {confirm.kind === 'hire' && (
                                    <label className="flex items-start gap-3 rounded-lg border bg-muted/40 p-3">
                                        <Checkbox
                                            checked={sendInvitation}
                                            onCheckedChange={(value) =>
                                                toggleSendInvitation(
                                                    value === true,
                                                )
                                            }
                                            className="mt-0.5"
                                        />
                                        <span className="space-y-0.5">
                                            <Label className="cursor-pointer">
                                                Invite the new hire to the app
                                            </Label>
                                            <span className="block text-xs text-muted-foreground">
                                                Emails them a link and a code to
                                                claim this record with an
                                                account they set up themselves.
                                                You can invite them later from
                                                App access instead.
                                            </span>
                                        </span>
                                    </label>
                                )}
                            </div>
                        ) : undefined
                    }
                    onConfirm={confirm.run}
                />
            )}
        </CandidateEmailContext>
    );
}

RecruitmentPipeline.layout = (props: PipelinePageProps) => ({
    breadcrumbs: [
        { title: 'Recruitment', href: recruitmentRoutes.index },
        {
            title: props.posting.title,
            href: recruitmentRoutes.show(props.posting.hashid),
        },
    ],
});
