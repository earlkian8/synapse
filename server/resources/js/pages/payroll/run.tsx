import { Head, router, usePage } from '@inertiajs/react';
import {
    Ban,
    BadgeCheck,
    CalendarClock,
    ChevronDown,
    Download,
    FileArchive,
    FileSpreadsheet,
    FileText,
    Landmark,
    RefreshCw,
    RotateCcw,
    Search,
    Send,
    Trash2,
    TriangleAlert,
    UserPlus,
    Users,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataTable,
    EmptyTableRow,
    PageBody,
    PageHeader,
    rowOpens,
    SortableHead,
    TableCard,
    TablePagination,
    useClientPagination,
} from '@/components/data-table';
import { PersonAvatar } from '@/components/person-avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    RunKindBadge,
    RunStatusBadge,
} from '@/features/payroll/components/badges';
import { CompositionBar } from '@/features/payroll/components/composition-bar';
import { PayslipDialog } from '@/features/payroll/components/payslip-dialog';
import {
    AddPeopleDialog,
    VoidRunDialog,
} from '@/features/payroll/components/run-dialogs';
import {
    BASIC_CATEGORIES,
    calendarDate,
    dateTime,
    EARNING_LABELS,
    money,
    STATUS_HINTS,
    WARNINGS,
    warningLabel,
} from '@/features/payroll/constants';
import { payrollRoutes } from '@/features/payroll/routes';
import type {
    PayslipRow,
    RunDetail,
    RunPageProps,
    WarningGroup,
} from '@/features/payroll/types';
import { cn } from '@/lib/utils';

type Sort = 'name' | 'gross' | 'deductions' | 'net';

type Confirm = {
    title: string;
    description: ReactNode;
    confirmLabel: string;
    destructive?: boolean;
    run: (done: () => void) => void;
};

/**
 * One pay run (ADR 0118): where it stands, where its money goes, what to look
 * at before approving, and its register — every payslip, each opening whole.
 */
export default function PayrollRun() {
    const { run, payslips, breakdown, warnings, selected, addable, can } =
        usePage<RunPageProps>().props;

    const draft = run.status === 'draft';
    const editable = draft && can.manage;

    const [query, setQuery] = useState('');
    const [flagged, setFlagged] = useState(false);
    const [sort, setSort] = useState<Sort>('name');
    const [direction, setDirection] = useState<'asc' | 'desc'>('asc');
    const [confirm, setConfirm] = useState<Confirm | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [voiding, setVoiding] = useState(false);
    const [adding, setAdding] = useState(false);
    const [slipOpen, setSlipOpen] = useState(selected !== null);

    const rows = useMemo(() => {
        const q = query.trim().toLowerCase();
        const dir = direction === 'asc' ? 1 : -1;

        return payslips
            .filter(
                (p) =>
                    !flagged ||
                    p.warning_codes.some((c) => WARNINGS[c]?.level !== 'info'),
            )
            .filter(
                (p) =>
                    !q ||
                    [p.name, p.employee_no ?? '', p.department ?? '']
                        .join(' ')
                        .toLowerCase()
                        .includes(q),
            )
            .sort((a, b) =>
                sort === 'name'
                    ? a.name.localeCompare(b.name) * dir
                    : (a[sort] - b[sort]) * dir,
            );
    }, [payslips, query, flagged, sort, direction]);

    const page = useClientPagination(
        rows,
        [query, flagged, sort, direction].join('|'),
    );

    const sortable = (key: Sort) => ({
        active: sort === key,
        direction,
        onSort: () => {
            if (key === sort) {
                setDirection((d) => (d === 'asc' ? 'desc' : 'asc'));
            } else {
                setSort(key);
                setDirection(key === 'name' ? 'asc' : 'desc');
            }
        },
    });

    // ── The payslip dialog lives in the URL (?payslip=…), so it can be linked.
    const openPayslip = (hashid: string) =>
        router.get(
            payrollRoutes.run(run.hashid),
            { payslip: hashid },
            {
                only: ['selected'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onSuccess: () => setSlipOpen(true),
            },
        );

    const closePayslip = (open: boolean) => {
        setSlipOpen(open);

        if (!open) {
            router.get(
                payrollRoutes.run(run.hashid),
                {},
                {
                    only: ['selected'],
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        }
    };

    const index = selected
        ? rows.findIndex((r) => r.hashid === selected.hashid)
        : -1;
    const selectedRow = selected
        ? (payslips.find((r) => r.hashid === selected.hashid) ?? null)
        : null;

    // ── Actions.
    const ask = (config: Confirm) => {
        setConfirm(config);
        setConfirmOpen(true);
    };

    const options = (done: () => void) => ({
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => {
            setProcessing(false);
            done();
        },
    });

    const close = () => setConfirmOpen(false);

    const blocking = warnings.filter(
        (w) => WARNINGS[w.code]?.level === 'block',
    );
    const checks = warnings.filter((w) => WARNINGS[w.code]?.level === 'check');

    const approve = () =>
        ask({
            title: `Approve ${run.reference}?`,
            description: (
                <>
                    The run is locked: no more recomputing or adjustments unless
                    it is reopened. Net pay of{' '}
                    <span className="font-medium text-foreground">
                        {money(run.net)}
                    </span>{' '}
                    for {run.employee_count}{' '}
                    {run.employee_count === 1 ? 'person' : 'people'}.
                    {checks.length > 0 && (
                        <span className="mt-2 block text-amber-700 dark:text-amber-300">
                            {checks.reduce((n, w) => n + w.count, 0)} things are
                            still flagged to check.
                        </span>
                    )}
                </>
            ),
            confirmLabel: 'Approve',
            run: (done) =>
                router.patch(
                    payrollRoutes.approve(run.hashid),
                    {},
                    options(done),
                ),
        });

    const release = () =>
        ask({
            title: `Release ${run.reference}?`,
            description:
                'Payslips are published to employees and they are told. Loan repayments in it count from now on. Do this once the pay is in their accounts.',
            confirmLabel: 'Release payslips',
            run: (done) =>
                router.patch(
                    payrollRoutes.release(run.hashid),
                    {},
                    options(done),
                ),
        });

    const reopen = () =>
        ask({
            title: `Reopen ${run.reference}?`,
            description:
                'It goes back to a draft, to be recomputed or adjusted and approved again.',
            confirmLabel: 'Reopen as draft',
            run: (done) =>
                router.patch(
                    payrollRoutes.reopen(run.hashid),
                    {},
                    options(done),
                ),
        });

    const recompute = () =>
        ask({
            title: 'Recompute every payslip?',
            description:
                'Each payslip is worked out again from attendance, leave, pay items, loans and the settings as they stand now. Adjustments added by hand are kept.',
            confirmLabel: 'Recompute',
            run: (done) =>
                router.post(
                    payrollRoutes.recompute(run.hashid),
                    {},
                    options(done),
                ),
        });

    const remove = () =>
        ask({
            title: `Delete ${run.reference}?`,
            description:
                'The draft and its payslips are deleted. Nobody has been paid from it.',
            confirmLabel: 'Delete draft',
            destructive: true,
            run: (done) =>
                router.delete(payrollRoutes.destroy(run.hashid), options(done)),
        });

    const removePayslip = (row: PayslipRow) =>
        ask({
            title: `Take ${row.name} out of this run?`,
            description:
                'Their payslip is deleted. They can be added back, or paid in another run for these dates.',
            confirmLabel: 'Remove from run',
            destructive: true,
            run: (done) =>
                router.delete(payrollRoutes.payslipDestroy(row.hashid), {
                    ...options(done),
                    onSuccess: () => setSlipOpen(false),
                }),
        });

    return (
        <>
            <Head title={`${run.reference} · Payroll`} />

            <PageBody>
                <PageHeader
                    back={{
                        href: payrollRoutes.runs,
                        label: 'Back to pay runs',
                    }}
                    title={run.reference}
                    badges={
                        <>
                            <RunStatusBadge status={run.status} />
                            <RunKindBadge
                                kind={run.kind}
                                label={run.kind_label}
                            />
                        </>
                    }
                    description={
                        <>
                            {run.period_label}, paid{' '}
                            {calendarDate(run.pay_date)}
                            {run.options.selection === 'department' &&
                            run.options.department
                                ? `, ${run.options.department} only`
                                : ''}
                        </>
                    }
                    actions={
                        <>
                            <ExportMenu run={run} />
                            {editable && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={recompute}
                                >
                                    <RefreshCw className="size-4" />
                                    Recompute
                                </Button>
                            )}
                            {draft && can.approve && (
                                <Button
                                    size="sm"
                                    onClick={approve}
                                    disabled={
                                        blocking.length > 0 ||
                                        run.employee_count === 0
                                    }
                                >
                                    <BadgeCheck className="size-4" />
                                    Approve
                                </Button>
                            )}
                            {run.status === 'approved' && can.approve && (
                                <>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={reopen}
                                    >
                                        <RotateCcw className="size-4" />
                                        Reopen
                                    </Button>
                                    <Button size="sm" onClick={release}>
                                        <Send className="size-4" />
                                        Release
                                    </Button>
                                </>
                            )}
                            {(run.status === 'approved' ||
                                run.status === 'released') &&
                                can.approve && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="text-rose-600 hover:text-rose-700 dark:text-rose-400"
                                        onClick={() => setVoiding(true)}
                                    >
                                        <Ban className="size-4" />
                                        Void
                                    </Button>
                                )}
                            {editable && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="text-rose-600 hover:text-rose-700 dark:text-rose-400"
                                    onClick={remove}
                                >
                                    <Trash2 className="size-4" />
                                    Delete
                                </Button>
                            )}
                        </>
                    }
                />

                {run.status === 'void' && (
                    <div className="rounded-xl border border-border bg-muted/40 px-4 py-3 text-sm">
                        <p className="font-medium">
                            Voided {dateTime(run.voided_at)}
                            {run.voided_by ? ` by ${run.voided_by}` : ''}
                        </p>
                        <p className="text-muted-foreground">
                            {run.void_reason}
                        </p>
                    </div>
                )}

                <Lifecycle run={run} />

                <section className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="rounded-xl border border-sidebar-border/70 bg-card p-4 sm:p-5 dark:border-sidebar-border">
                        <dl className="grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-4">
                            <Figure
                                label="Gross pay"
                                value={money(run.gross)}
                            />
                            <Figure
                                label="Deductions"
                                value={money(run.deductions)}
                            />
                            <Figure
                                label="Net pay"
                                value={money(run.net)}
                                strong
                            />
                            <Figure
                                label="Company share"
                                value={money(run.employer_cost)}
                                hint="SSS, PhilHealth and Pag-IBIG on top of pay"
                            />
                        </dl>
                        <div className="mt-5">
                            <CompositionBar
                                gross={run.gross}
                                net={run.net}
                                breakdown={breakdown}
                            />
                        </div>
                        <EarningsList breakdown={breakdown} />
                    </div>

                    <Checks
                        warnings={warnings}
                        onOpen={openPayslip}
                        notes={run.notes}
                    />
                </section>

                <TableCard
                    title="Register"
                    count={payslips.length}
                    actions={
                        <>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                    placeholder="Search people"
                                    aria-label="Search the register"
                                    className="h-8 w-48 pl-8"
                                />
                            </div>
                            <Button
                                variant={flagged ? 'secondary' : 'outline'}
                                size="sm"
                                aria-pressed={flagged}
                                onClick={() => setFlagged((v) => !v)}
                            >
                                <TriangleAlert className="size-4" />
                                Needs a look
                            </Button>
                            {editable && run.kind !== 'final_pay' && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setAdding(true)}
                                >
                                    <UserPlus className="size-4" />
                                    Add people
                                </Button>
                            )}
                        </>
                    }
                >
                    <DataTable>
                        <TableHeader>
                            <TableRow>
                                <SortableHead {...sortable('name')}>
                                    Employee
                                </SortableHead>
                                <TableHead className="text-right">
                                    Days
                                </TableHead>
                                <SortableHead
                                    {...sortable('gross')}
                                    align="right"
                                    className="text-right"
                                >
                                    Gross
                                </SortableHead>
                                <SortableHead
                                    {...sortable('deductions')}
                                    align="right"
                                    className="text-right"
                                >
                                    Deductions
                                </SortableHead>
                                <SortableHead
                                    {...sortable('net')}
                                    align="right"
                                    className="text-right"
                                >
                                    Net pay
                                </SortableHead>
                                <TableHead className="w-28" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {page.rows.length === 0 && (
                                <EmptyTableRow
                                    colSpan={6}
                                    icon={Users}
                                    title={
                                        payslips.length === 0
                                            ? 'Nobody in this run'
                                            : 'Nobody matches'
                                    }
                                    description={
                                        payslips.length === 0 && editable
                                            ? 'Add the people to pay, or delete this draft.'
                                            : undefined
                                    }
                                />
                            )}
                            {page.rows.map((row) => (
                                <TableRow
                                    key={row.hashid}
                                    {...rowOpens(() => openPayslip(row.hashid))}
                                >
                                    <TableCell className="max-w-72">
                                        <div className="flex items-center gap-2.5">
                                            <PersonAvatar
                                                name={row.name}
                                                initials={row.initials}
                                                photo={row.photo}
                                                className="size-8"
                                            />
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {row.name}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {[
                                                        row.employee_no,
                                                        row.department,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(', ')}
                                                </p>
                                            </div>
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right text-sm text-muted-foreground tabular-nums">
                                        {row.days_worked ?? '—'}
                                    </TableCell>
                                    <TableCell className="text-right text-sm tabular-nums">
                                        {money(row.gross)}
                                    </TableCell>
                                    <TableCell className="text-right text-sm text-muted-foreground tabular-nums">
                                        {money(row.deductions)}
                                    </TableCell>
                                    <TableCell
                                        className={cn(
                                            'text-right text-sm font-semibold tabular-nums',
                                            row.net < 0 &&
                                                'text-rose-600 dark:text-rose-400',
                                        )}
                                    >
                                        {money(row.net)}
                                    </TableCell>
                                    <TableCell>
                                        <RowFlags row={row} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </DataTable>
                    {rows.length > 0 && (
                        <div className="border-t px-4 py-3">
                            <TablePagination
                                meta={page.meta}
                                perPage={page.perPage}
                                onPage={page.setPage}
                                onPerPage={page.setPerPage}
                            />
                        </div>
                    )}
                </TableCard>
            </PageBody>

            <PayslipDialog
                payslip={selected}
                row={selectedRow}
                open={slipOpen && selected !== null}
                editable={editable}
                previous={index > 0 ? rows[index - 1].hashid : null}
                next={
                    index >= 0 && index < rows.length - 1
                        ? rows[index + 1].hashid
                        : null
                }
                onOpenChange={closePayslip}
                onStep={openPayslip}
                onRemove={removePayslip}
            />

            <VoidRunDialog run={run} open={voiding} onOpenChange={setVoiding} />
            {editable && (
                <AddPeopleDialog
                    run={run}
                    people={addable}
                    open={adding}
                    onOpenChange={setAdding}
                />
            )}

            {confirm && (
                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title={confirm.title}
                    description={confirm.description}
                    confirmLabel={confirm.confirmLabel}
                    destructive={confirm.destructive}
                    processing={processing}
                    onConfirm={() => confirm.run(close)}
                />
            )}
        </>
    );
}

/** Draft → Approved → Released, with who did each and when. */
function Lifecycle({ run }: { run: RunDetail }) {
    if (run.status === 'void') {
        return null;
    }

    const steps = [
        {
            key: 'draft',
            label: 'Generated',
            who: run.created_by,
            at: run.computed_at ?? run.created_at,
            done: true,
        },
        {
            key: 'approved',
            label: 'Approved',
            who: run.approved_by,
            at: run.approved_at,
            done: run.status === 'approved' || run.status === 'released',
        },
        {
            key: 'released',
            label: 'Released',
            who: run.released_by,
            at: run.released_at,
            done: run.status === 'released',
        },
    ];

    return (
        <div className="flex flex-col gap-3 rounded-xl border border-sidebar-border/70 bg-card px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-sidebar-border">
            <ol className="flex flex-wrap items-center gap-x-2 gap-y-2">
                {steps.map((step, i) => (
                    <li key={step.key} className="flex items-center gap-2">
                        {i > 0 && (
                            <span
                                aria-hidden
                                className={cn(
                                    'h-px w-6 sm:w-10',
                                    step.done ? 'bg-[#0ABFBF]' : 'bg-border',
                                )}
                            />
                        )}
                        <span
                            className={cn(
                                'flex size-6 items-center justify-center rounded-full border text-xs font-semibold',
                                step.done
                                    ? 'border-[#0ABFBF] bg-[#0ABFBF] text-white'
                                    : 'border-border text-muted-foreground',
                            )}
                        >
                            {i + 1}
                        </span>
                        <span className="text-sm">
                            <span
                                className={cn(
                                    'font-medium',
                                    !step.done && 'text-muted-foreground',
                                )}
                            >
                                {step.label}
                            </span>
                            {step.done && step.at && (
                                <span className="block text-xs text-muted-foreground">
                                    {dateTime(step.at)}
                                    {step.who ? `, ${step.who}` : ''}
                                </span>
                            )}
                        </span>
                    </li>
                ))}
            </ol>
            <p className="text-sm text-muted-foreground sm:max-w-sm sm:text-right">
                {STATUS_HINTS[run.status]}
            </p>
        </div>
    );
}

function Figure({
    label,
    value,
    hint,
    strong = false,
}: {
    label: string;
    value: string;
    hint?: string;
    strong?: boolean;
}) {
    return (
        <div className="min-w-0">
            <dt className="text-xs font-medium text-muted-foreground">
                {label}
            </dt>
            <dd
                className={cn(
                    'truncate text-xl font-semibold tracking-tight',
                    strong && 'text-[#08767c] dark:text-[#0ABFBF]',
                )}
                title={hint}
            >
                {value}
            </dd>
        </div>
    );
}

/** What the gross is made of, by kind of earning. */
function EarningsList({ breakdown }: { breakdown: RunPageProps['breakdown'] }) {
    const basic = breakdown.earnings
        .filter((e) => BASIC_CATEGORIES.includes(e.category))
        .reduce((sum, e) => sum + e.amount, 0);
    const rest = breakdown.earnings.filter(
        (e) => !BASIC_CATEGORIES.includes(e.category),
    );
    const lines = [
        ...(basic !== 0 ? [{ category: 'basic', amount: basic }] : []),
        ...rest,
    ];

    if (lines.length === 0) {
        return null;
    }

    return (
        <div className="mt-5 border-t border-border pt-4">
            <h3 className="mb-2 text-sm font-medium">
                What the gross is made of
            </h3>
            <dl className="grid gap-x-8 gap-y-1.5 sm:grid-cols-2">
                {lines.map((line) => (
                    <div
                        key={line.category}
                        className="flex items-baseline justify-between gap-3 text-sm"
                    >
                        <dt className="text-muted-foreground">
                            {line.category === 'basic'
                                ? 'Basic pay, less absences and lateness'
                                : (EARNING_LABELS[line.category] ??
                                  line.category)}
                        </dt>
                        <dd className="tabular-nums">{money(line.amount)}</dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

/** What to look at before approving, grouped, each name opening its payslip. */
function Checks({
    warnings,
    onOpen,
    notes,
}: {
    warnings: WarningGroup[];
    onOpen: (hashid: string) => void;
    notes: string | null;
}) {
    const [open, setOpen] = useState<string | null>(null);

    return (
        <div className="flex flex-col rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border">
            <div className="border-b border-border px-4 py-2.5">
                <h2 className="text-sm font-semibold">Before approving</h2>
                <p className="text-xs text-muted-foreground">
                    {warnings.length === 0
                        ? 'Nothing flagged on any payslip.'
                        : 'Flagged while working the payslips out.'}
                </p>
            </div>
            {warnings.length > 0 && (
                <ul className="divide-y divide-border">
                    {warnings.map((group) => {
                        const level = WARNINGS[group.code]?.level ?? 'check';
                        const expanded = open === group.code;

                        return (
                            <li key={group.code}>
                                <button
                                    type="button"
                                    onClick={() =>
                                        setOpen(expanded ? null : group.code)
                                    }
                                    aria-expanded={expanded}
                                    className="flex w-full items-center gap-2.5 px-4 py-2 text-left text-sm hover:bg-muted/40"
                                >
                                    <span
                                        aria-hidden
                                        className={cn(
                                            'size-2 shrink-0 rounded-full',
                                            level === 'block'
                                                ? 'bg-rose-500'
                                                : level === 'check'
                                                  ? 'bg-amber-500'
                                                  : 'bg-slate-400',
                                        )}
                                    />
                                    <span className="min-w-0 flex-1 truncate">
                                        {warningLabel(group.code)}
                                        {level === 'block' && (
                                            <span className="sr-only">
                                                {' '}
                                                (stops approval)
                                            </span>
                                        )}
                                    </span>
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        {group.count}
                                    </span>
                                    <ChevronDown
                                        className={cn(
                                            'size-4 text-muted-foreground transition-transform',
                                            expanded && 'rotate-180',
                                        )}
                                    />
                                </button>
                                {expanded && (
                                    <ul className="max-h-60 overflow-y-auto pb-2">
                                        {group.people.map((person, i) => (
                                            <li key={`${person.hashid}-${i}`}>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        onOpen(person.hashid)
                                                    }
                                                    className="block w-full px-4 py-1.5 pl-8 text-left hover:bg-muted/40"
                                                >
                                                    <span className="block text-sm font-medium">
                                                        {person.name}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {person.message}
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
            {notes && (
                <div className="mt-auto border-t border-border px-4 py-3 text-sm">
                    <p className="text-xs font-medium text-muted-foreground">
                        Notes
                    </p>
                    <p>{notes}</p>
                </div>
            )}
        </div>
    );
}

/** A row's flags: problems to look at, and gaps in the employee's record. */
function RowFlags({ row }: { row: PayslipRow }) {
    const problems = row.warning_codes.filter(
        (c) => WARNINGS[c]?.level !== 'info',
    );

    return (
        <div className="flex items-center justify-end gap-1.5">
            {problems.length > 0 && (
                <span
                    title={problems.map(warningLabel).join(', ')}
                    className="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-1.5 py-0.5 text-xs font-medium text-amber-700 dark:text-amber-300"
                >
                    <TriangleAlert className="size-3" />
                    {problems.length}
                    <span className="sr-only">
                        {' '}
                        flagged: {problems.map(warningLabel).join(', ')}
                    </span>
                </span>
            )}
            {!row.has_bank && (
                <span
                    title="No bank account: left out of the bank file"
                    className="inline-flex items-center rounded-full bg-muted px-1.5 py-0.5 text-muted-foreground"
                >
                    <Landmark className="size-3" />
                    <span className="sr-only">No bank account</span>
                </span>
            )}
        </div>
    );
}

/** Everything the run can be downloaded as. */
function ExportMenu({ run }: { run: RunDetail }) {
    const item = (
        href: string,
        icon: ReactNode,
        label: string,
        hint: string,
    ) => (
        <DropdownMenuItem asChild>
            <a href={href} className="flex items-start gap-2.5">
                <span className="mt-0.5 text-muted-foreground">{icon}</span>
                <span>
                    <span className="block text-sm">{label}</span>
                    <span className="block text-xs text-muted-foreground">
                        {hint}
                    </span>
                </span>
            </a>
        </DropdownMenuItem>
    );

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" size="sm">
                    <Download className="size-4" />
                    Export
                    <ChevronDown className="size-3.5 opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72">
                <DropdownMenuLabel>Register</DropdownMenuLabel>
                {item(
                    payrollRoutes.register(run.hashid, 'xlsx'),
                    <FileSpreadsheet className="size-4" />,
                    'Excel workbook',
                    'Every payslip as a row, with totals',
                )}
                {item(
                    payrollRoutes.register(run.hashid, 'pdf'),
                    <FileText className="size-4" />,
                    'PDF, for signing',
                    'Landscape, with sign-off lines',
                )}
                {item(
                    payrollRoutes.register(run.hashid, 'csv'),
                    <FileText className="size-4" />,
                    'CSV',
                    'For another payroll or accounting system',
                )}
                <DropdownMenuSeparator />
                <DropdownMenuLabel>To pay and to hand out</DropdownMenuLabel>
                {item(
                    payrollRoutes.bank(run.hashid),
                    <Landmark className="size-4" />,
                    'Bank file',
                    'Account, name and amount, for a bulk credit',
                )}
                {item(
                    payrollRoutes.payslipsZip(run.hashid),
                    <FileArchive className="size-4" />,
                    'Every payslip as PDF',
                    'One ZIP, a PDF per person',
                )}
                {run.kind !== 'thirteenth_month' && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuLabel>
                            Daily time records
                        </DropdownMenuLabel>
                        {item(
                            payrollRoutes.runTimeRecords(run.hashid, 'pdf'),
                            <CalendarClock className="size-4" />,
                            'Every DTR as PDF, for signing',
                            'A page per person, for the run’s dates',
                        )}
                        {item(
                            payrollRoutes.runTimeRecords(run.hashid, 'xlsx'),
                            <FileSpreadsheet className="size-4" />,
                            'Every DTR as Excel',
                            'A summary, then a sheet per person',
                        )}
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

PayrollRun.layout = (props: RunPageProps) => ({
    breadcrumbs: [
        { title: 'Payroll', href: payrollRoutes.runs },
        {
            title: props.run.reference,
            href: payrollRoutes.run(props.run.hashid),
        },
    ],
});
