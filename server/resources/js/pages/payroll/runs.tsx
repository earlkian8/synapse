import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    BadgeCheck,
    CalendarRange,
    FilePen,
    Settings2,
    TrendingUp,
    Wallet,
    WalletCards,
} from 'lucide-react';
import { useState } from 'react';
import {
    DataTable,
    EmptyTableRow,
    ListToolbar,
    PageBody,
    PageHeader,
    rowOpens,
    SearchInput,
    StatTiles,
    TableCard,
    TablePagination,
} from '@/components/data-table';
import { Button } from '@/components/ui/button';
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
import { GenerateRunDialog } from '@/features/payroll/components/generate-run-dialog';
import { PayrollNav } from '@/features/payroll/components/payroll-nav';
import {
    calendarDate,
    compactMoney,
    money,
} from '@/features/payroll/constants';
import { payrollRoutes } from '@/features/payroll/routes';
import type {
    RunSummary,
    RunView,
    RunsPageProps,
} from '@/features/payroll/types';
import { cn } from '@/lib/utils';

const VIEWS: { key: RunView; label: string }[] = [
    { key: 'open', label: 'Open' },
    { key: 'released', label: 'Released' },
    { key: 'void', label: 'Void' },
];

/**
 * Payroll → Pay runs (ADR 0118): every run, the open ones first. Generate
 * works a whole payroll out from attendance in one go; a run opens on its
 * register.
 */
export default function PayrollRuns() {
    const { runs, filters, counts, stats, generate, can } =
        usePage<RunsPageProps>().props;
    const [generating, setGenerating] = useState(false);

    const visit = (params: Record<string, string | number | undefined>) =>
        router.get(
            payrollRoutes.runs,
            { ...filters, ...params },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const empty = runs.data.length === 0;

    return (
        <>
            <Head title="Payroll" />

            <PageBody>
                <PageHeader
                    title="Payroll"
                    description="Pay worked out from attendance, leave and each person’s pay setup, checked as a draft, then approved and released."
                    actions={<PayrollNav current="runs" />}
                />

                <StatTiles
                    tiles={[
                        {
                            key: 'drafts',
                            label: 'Drafts to finish',
                            value: stats.drafts,
                            icon: FilePen,
                            accent: stats.drafts > 0 ? 'amber' : 'slate',
                        },
                        {
                            key: 'approved',
                            label: 'Approved, not released',
                            value: stats.awaiting_release,
                            icon: BadgeCheck,
                            accent:
                                stats.awaiting_release > 0 ? 'sky' : 'slate',
                        },
                        {
                            key: 'last',
                            label: stats.last_label
                                ? `Net pay, ${stats.last_label}`
                                : 'Last net payroll',
                            value:
                                stats.last_net === null
                                    ? '—'
                                    : compactMoney(stats.last_net),
                            icon: Wallet,
                            accent: 'teal',
                        },
                        {
                            key: 'year',
                            label: `Gross paid in ${stats.year}`,
                            value: compactMoney(stats.year_gross),
                            icon: TrendingUp,
                            accent: 'emerald',
                        },
                    ]}
                />

                <TableCard
                    title="Pay runs"
                    count={runs.meta.total}
                    actions={
                        <>
                            {can.settings && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={payrollRoutes.settings}>
                                        <Settings2 className="size-4" />
                                        Settings
                                    </Link>
                                </Button>
                            )}
                            {can.manage && (
                                <Button
                                    size="sm"
                                    onClick={() => setGenerating(true)}
                                >
                                    <CalendarRange className="size-4" />
                                    Generate payroll
                                </Button>
                            )}
                        </>
                    }
                >
                    <div className="space-y-3 border-b px-4 py-3">
                        <div
                            role="tablist"
                            aria-label="Which runs"
                            className="flex gap-4 overflow-x-auto border-b"
                        >
                            {VIEWS.map((view) => (
                                <button
                                    key={view.key}
                                    role="tab"
                                    type="button"
                                    aria-selected={filters.view === view.key}
                                    onClick={() =>
                                        visit({
                                            view: view.key,
                                            page: undefined,
                                        })
                                    }
                                    className={cn(
                                        'border-b-2 pb-2 text-sm font-medium whitespace-nowrap transition-colors',
                                        filters.view === view.key
                                            ? 'border-[#0ABFBF] text-foreground'
                                            : 'border-transparent text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {view.label}
                                    <span className="ml-1.5 text-xs text-muted-foreground tabular-nums">
                                        {counts[view.key]}
                                    </span>
                                </button>
                            ))}
                        </div>
                        <ListToolbar
                            filtered={filters.search !== ''}
                            onReset={() => visit({ search: '' })}
                        >
                            <SearchInput
                                value={filters.search}
                                onSearch={(search) =>
                                    visit({ search, page: undefined })
                                }
                                placeholder="Search a reference or note"
                                label="Search pay runs"
                            />
                        </ListToolbar>
                    </div>
                    <DataTable>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Run</TableHead>
                                <TableHead>Period</TableHead>
                                <TableHead>Pay date</TableHead>
                                <TableHead className="text-right">
                                    People
                                </TableHead>
                                <TableHead className="text-right">
                                    Gross
                                </TableHead>
                                <TableHead className="text-right">
                                    Net pay
                                </TableHead>
                                <TableHead>Status</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {empty && (
                                <EmptyTableRow
                                    colSpan={7}
                                    icon={WalletCards}
                                    title={
                                        filters.search
                                            ? 'No run matches'
                                            : filters.view === 'open'
                                              ? 'No payroll in progress'
                                              : filters.view === 'released'
                                                ? 'Nothing released yet'
                                                : 'No voided runs'
                                    }
                                    description={
                                        !filters.search &&
                                        filters.view === 'open'
                                            ? 'Generate a payroll to work out everyone’s pay for a period from their attendance. It opens as a draft to check before anyone is paid.'
                                            : undefined
                                    }
                                    action={
                                        !filters.search &&
                                        filters.view === 'open' &&
                                        can.manage && (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    setGenerating(true)
                                                }
                                            >
                                                <CalendarRange className="size-4" />
                                                Generate payroll
                                            </Button>
                                        )
                                    }
                                />
                            )}
                            {runs.data.map((run) => (
                                <RunRow key={run.hashid} run={run} />
                            ))}
                        </TableBody>
                    </DataTable>
                    {runs.meta.last_page > 1 && (
                        <div className="border-t px-4 py-3">
                            <TablePagination
                                meta={runs.meta}
                                perPage={runs.meta.per_page}
                                onPage={(page) => visit({ page })}
                                onPerPage={(per_page) =>
                                    visit({ per_page, page: undefined })
                                }
                            />
                        </div>
                    )}
                </TableCard>
            </PageBody>

            {can.manage && (
                <GenerateRunDialog
                    options={generate}
                    open={generating}
                    onOpenChange={setGenerating}
                />
            )}
        </>
    );
}

function RunRow({ run }: { run: RunSummary }) {
    const voided = run.status === 'void';

    return (
        <TableRow {...rowOpens(payrollRoutes.run(run.hashid))}>
            <TableCell>
                <div className="flex items-center gap-2">
                    <span
                        className={cn(
                            'font-medium tabular-nums',
                            voided && 'text-muted-foreground',
                        )}
                    >
                        {run.reference}
                    </span>
                    <RunKindBadge kind={run.kind} label={run.kind_label} />
                </div>
            </TableCell>
            <TableCell className="text-sm whitespace-nowrap">
                {run.period_label}
            </TableCell>
            <TableCell className="text-sm whitespace-nowrap">
                {calendarDate(run.pay_date)}
            </TableCell>
            <TableCell className="text-right text-sm tabular-nums">
                {run.employee_count}
            </TableCell>
            <TableCell className="text-right text-sm tabular-nums">
                {money(run.gross)}
            </TableCell>
            <TableCell
                className={cn(
                    'text-right text-sm font-medium tabular-nums',
                    voided && 'text-muted-foreground line-through',
                )}
            >
                {money(run.net)}
            </TableCell>
            <TableCell>
                <RunStatusBadge status={run.status} />
            </TableCell>
        </TableRow>
    );
}

PayrollRuns.layout = {
    breadcrumbs: [{ title: 'Payroll', href: payrollRoutes.runs }],
};
