import { Head, router, usePage } from '@inertiajs/react';
import {
    AlarmClockOff,
    CalendarClock,
    ChevronDown,
    Download,
    FileSpreadsheet,
    FileText,
    Hourglass,
    Timer,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import {
    DataTable,
    EmptyTableRow,
    FilterSelect,
    ListToolbar,
    PageBody,
    PageHeader,
    rowOpens,
    SearchInput,
    StatTiles,
    TableCard,
    TablePagination,
} from '@/components/data-table';
import { PersonAvatar } from '@/components/person-avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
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
import { STATUS_DOT } from '@/features/attendance/constants';
import { PayrollNav } from '@/features/payroll/components/payroll-nav';
import { TimeRecordDialog } from '@/features/payroll/components/time-record-dialog';
import { payrollRoutes } from '@/features/payroll/routes';
import { DAY_STATUS_LABELS, duration } from '@/features/payroll/time-records';
import type {
    TimeRecordRow,
    TimeRecordsPageProps,
} from '@/features/payroll/types';
import { cn } from '@/lib/utils';

/**
 * Payroll → DTR (ADR 0122): everybody's daily time record for a pay
 * period — each day's morning and afternoon, and the minutes late, under and
 * over — read from the attendance the payroll pays from. A row opens the
 * person's record; each downloads as a PDF to sign or as Excel, one person or
 * everybody in view.
 */
export default function PayrollTimeRecords() {
    const {
        period,
        presets,
        people,
        stats,
        filters,
        departments,
        selected,
        max_days,
        max_people,
    } = usePage<TimeRecordsPageProps>().props;
    const [open, setOpen] = useState(selected !== null);

    const base = { from: period.from, to: period.to, ...filters };

    const visit = (
        params: Record<string, string | number | null | undefined>,
    ) =>
        router.get(
            payrollRoutes.timeRecords,
            { ...base, employee: undefined, ...params },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const openPerson = (id: number) =>
        router.get(
            payrollRoutes.timeRecords,
            { ...base, page: people.meta.current_page, employee: id },
            {
                only: ['selected'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onSuccess: () => setOpen(true),
            },
        );

    const ids = people.data.map((row) => row.employee.id);
    const at = selected ? ids.indexOf(selected.employee.id) : -1;
    const filtered = filters.search !== '' || filters.department !== null;
    const tooMany = stats.people > max_people;

    return (
        <>
            <Head title={`DTR, ${period.label}`} />

            <PageBody>
                <PageHeader
                    title="Payroll"
                    description="Everybody’s daily time record for a pay period: each morning and afternoon in and out, and the time late, under and over that the payroll reads."
                    actions={<PayrollNav current="time-records" />}
                />

                <PeriodBar
                    key={`${period.from}-${period.to}`}
                    period={period}
                    presets={presets}
                    maxDays={max_days}
                    onPick={(from, to) => visit({ from, to, page: undefined })}
                />

                <StatTiles
                    tiles={[
                        {
                            key: 'people',
                            label: 'People with a record',
                            value: stats.people,
                            icon: Users,
                            accent: 'teal',
                        },
                        {
                            key: 'late',
                            label: 'Late arrivals',
                            value: stats.late,
                            icon: Timer,
                            accent: stats.late > 0 ? 'amber' : 'slate',
                        },
                        {
                            key: 'incomplete',
                            label: 'Days without a clock-out',
                            value: stats.incomplete,
                            icon: AlarmClockOff,
                            accent: stats.incomplete > 0 ? 'amber' : 'slate',
                            hint:
                                stats.incomplete > 0
                                    ? 'paid as worked'
                                    : undefined,
                        },
                        {
                            key: 'overtime',
                            label: 'Overtime awaiting approval',
                            value:
                                duration(stats.unapproved_overtime_minutes) ||
                                '0:00',
                            icon: Hourglass,
                            accent:
                                stats.unapproved_overtime_minutes > 0
                                    ? 'sky'
                                    : 'slate',
                            hint:
                                stats.unapproved_overtime_minutes > 0
                                    ? 'not paid until approved'
                                    : undefined,
                        },
                    ]}
                />

                <div className="flex flex-col gap-3">
                    <ListToolbar
                        filtered={filtered}
                        onReset={() =>
                            visit({
                                search: '',
                                department: null,
                                page: undefined,
                            })
                        }
                    >
                        <SearchInput
                            value={filters.search}
                            onSearch={(search) =>
                                visit({ search, page: undefined })
                            }
                            placeholder="Search by name or no.…"
                            label="Search people"
                        />
                        <FilterSelect
                            label="Filter by department"
                            value={
                                filters.department
                                    ? String(filters.department)
                                    : 'all'
                            }
                            onChange={(value) =>
                                visit({
                                    department:
                                        value === 'all' ? null : Number(value),
                                    page: undefined,
                                })
                            }
                            options={[
                                { value: 'all', label: 'All departments' },
                                ...departments.map((d) => ({
                                    value: String(d.id),
                                    label: d.name,
                                })),
                            ]}
                            className="w-48"
                        />
                    </ListToolbar>

                    <TableCard
                        title="Daily time records"
                        count={people.meta.total}
                        description={period.label}
                        actions={
                            people.meta.total > 0 && (
                                <DownloadAll
                                    href={(format) =>
                                        payrollRoutes.timeRecordsExport(
                                            format,
                                            {
                                                from: period.from,
                                                to: period.to,
                                                department: filters.department,
                                                search: filters.search,
                                            },
                                        )
                                    }
                                    count={stats.people}
                                    tooMany={tooMany}
                                    maxPeople={max_people}
                                />
                            )
                        }
                    >
                        <DataTable>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Employee</TableHead>
                                    <TableHead>Days</TableHead>
                                    <TableHead className="text-right">
                                        Present
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Absent
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Late
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Undertime
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Overtime
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Worked
                                    </TableHead>
                                    <TableHead className="w-20">
                                        <span className="sr-only">
                                            Download
                                        </span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {people.data.length === 0 && (
                                    <EmptyTableRow
                                        colSpan={9}
                                        icon={CalendarClock}
                                        title={
                                            filtered
                                                ? 'Nobody matches'
                                                : 'Nobody employed in this period'
                                        }
                                        description={
                                            filtered
                                                ? 'Try adjusting the search or filters.'
                                                : 'Choose another period. People are listed for the dates they were employed.'
                                        }
                                    />
                                )}
                                {people.data.map((row) => (
                                    <PersonRow
                                        key={row.employee.id}
                                        row={row}
                                        dates={period}
                                        onOpen={() =>
                                            openPerson(row.employee.id)
                                        }
                                    />
                                ))}
                            </TableBody>
                        </DataTable>
                        {people.meta.last_page > 1 && (
                            <div className="border-t px-4 py-3">
                                <TablePagination
                                    meta={people.meta}
                                    perPage={people.meta.per_page}
                                    onPage={(page) => visit({ page })}
                                    onPerPage={(per_page) =>
                                        visit({ per_page, page: undefined })
                                    }
                                />
                            </div>
                        )}
                    </TableCard>
                </div>
            </PageBody>

            <TimeRecordDialog
                card={selected}
                period={period}
                open={open && selected !== null}
                previous={at > 0 ? ids[at - 1] : null}
                next={at >= 0 && at < ids.length - 1 ? ids[at + 1] : null}
                onOpenChange={setOpen}
                onStep={openPerson}
            />
        </>
    );
}

/**
 * Which dates: the pay schedule's periods and the months in a click, or any
 * dates up to a pay period long.
 */
function PeriodBar({
    period,
    presets,
    maxDays,
    onPick,
}: {
    period: TimeRecordsPageProps['period'];
    presets: TimeRecordsPageProps['presets'];
    maxDays: number;
    onPick: (from: string, to: string) => void;
}) {
    const [from, setFrom] = useState(period.from);
    const [to, setTo] = useState(period.to);

    const days =
        from && to
            ? Math.round(
                  (Date.parse(`${to}T00:00:00Z`) -
                      Date.parse(`${from}T00:00:00Z`)) /
                      86_400_000,
              ) + 1
            : 0;
    const problem =
        !from || !to
            ? 'Choose both dates.'
            : days < 1
              ? 'The period ends on or after the day it starts.'
              : days > maxDays
                ? `A time record covers ${maxDays} days at most.`
                : null;
    const changed = from !== period.from || to !== period.to;

    return (
        <div className="flex flex-col gap-3 rounded-xl border border-sidebar-border/70 bg-card px-4 py-3 lg:flex-row lg:items-center lg:justify-between dark:border-sidebar-border">
            <div
                role="group"
                aria-label="Periods"
                className="flex flex-wrap gap-1.5"
            >
                {presets.map((preset) => {
                    const active =
                        preset.from === period.from && preset.to === period.to;

                    return (
                        <button
                            key={preset.key}
                            type="button"
                            aria-pressed={active}
                            onClick={() => onPick(preset.from, preset.to)}
                            className={cn(
                                'rounded-lg border px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                active
                                    ? 'border-[#0ABFBF] bg-[#0ABFBF]/10 text-[#08767c] dark:text-[#0ABFBF]'
                                    : 'border-border text-muted-foreground hover:bg-muted/50 hover:text-foreground',
                            )}
                        >
                            {preset.label}
                        </button>
                    );
                })}
            </div>

            <form
                className="flex flex-wrap items-center gap-2"
                onSubmit={(event) => {
                    event.preventDefault();

                    if (!problem) {
                        onPick(from, to);
                    }
                }}
            >
                <label className="sr-only" htmlFor="dtr-from">
                    From
                </label>
                <Input
                    id="dtr-from"
                    type="date"
                    value={from}
                    onChange={(e) => setFrom(e.target.value)}
                    className="h-9 w-40"
                    aria-invalid={problem !== null}
                />
                <span className="text-sm text-muted-foreground">to</span>
                <label className="sr-only" htmlFor="dtr-to">
                    To
                </label>
                <Input
                    id="dtr-to"
                    type="date"
                    value={to}
                    onChange={(e) => setTo(e.target.value)}
                    className="h-9 w-40"
                    aria-invalid={problem !== null}
                    aria-describedby="dtr-period-note"
                />
                <Button
                    type="submit"
                    size="sm"
                    variant="outline"
                    disabled={!changed || problem !== null}
                >
                    Show
                </Button>
                <p
                    id="dtr-period-note"
                    className={cn(
                        'w-full text-xs lg:w-auto',
                        problem && changed
                            ? 'text-rose-600 dark:text-rose-400'
                            : 'text-muted-foreground',
                    )}
                    aria-live="polite"
                >
                    {problem && changed
                        ? problem
                        : `${days} ${days === 1 ? 'day' : 'days'}`}
                </p>
            </form>
        </div>
    );
}

/** Everybody in view in one file: a page per person, or a sheet per person. */
function DownloadAll({
    href,
    count,
    tooMany,
    maxPeople,
}: {
    href: (format: 'pdf' | 'xlsx') => string;
    count: number;
    tooMany: boolean;
    maxPeople: number;
}) {
    const who = count === 1 ? '1 person' : `${count} people`;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button size="sm" variant="outline">
                    <Download className="size-4" />
                    Download all
                    <ChevronDown className="size-3.5 opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72">
                <DropdownMenuLabel className="font-normal text-muted-foreground">
                    {tooMany
                        ? `${who} is more than one file holds (${maxPeople}). Choose a department first.`
                        : `${who}, as filtered`}
                </DropdownMenuLabel>
                {(
                    [
                        [
                            'pdf',
                            <FileText key="i" className="size-4" />,
                            'PDF, for signing',
                            'A page per person, with the certification',
                        ],
                        [
                            'xlsx',
                            <FileSpreadsheet key="i" className="size-4" />,
                            'Excel workbook',
                            'A summary, then a sheet per person',
                        ],
                    ] as const
                ).map(([format, icon, label, hint]) => (
                    <DropdownMenuItem key={format} disabled={tooMany} asChild>
                        <a
                            href={tooMany ? undefined : href(format)}
                            target={format === 'pdf' ? '_blank' : undefined}
                            rel="noopener"
                            className="flex items-start gap-2.5"
                        >
                            <span className="mt-0.5 text-muted-foreground">
                                {icon}
                            </span>
                            <span>
                                <span className="block text-sm">{label}</span>
                                <span className="block text-xs text-muted-foreground">
                                    {hint}
                                </span>
                            </span>
                        </a>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function PersonRow({
    row,
    dates,
    onOpen,
}: {
    row: TimeRecordRow;
    dates: { from: string; to: string };
    onOpen: () => void;
}) {
    const { employee: person, totals: t } = row;
    const pending = t.overtime_minutes - t.approved_overtime_minutes;

    return (
        <TableRow {...rowOpens(onOpen)}>
            <TableCell className="max-w-64">
                <div className="flex items-center gap-2.5">
                    <PersonAvatar
                        name={person.name}
                        initials={person.initials}
                        photo={person.photo}
                        className="size-8"
                    />
                    <div className="min-w-0">
                        <p className="truncate font-medium">{person.name}</p>
                        <p className="truncate text-xs text-muted-foreground">
                            {[person.employee_no, person.department]
                                .filter(Boolean)
                                .join(', ')}
                        </p>
                    </div>
                </div>
            </TableCell>
            <TableCell>
                <PeriodStrip statuses={row.statuses} />
            </TableCell>
            <TableCell className="text-right text-sm tabular-nums">
                {t.days_present}
            </TableCell>
            <TableCell
                className={cn(
                    'text-right text-sm tabular-nums',
                    t.absences > 0 && 'text-rose-600 dark:text-rose-400',
                )}
            >
                {t.absences || '—'}
            </TableCell>
            <TableCell className="text-right text-sm tabular-nums">
                {t.late_minutes > 0 ? (
                    <span className="text-amber-700 dark:text-amber-300">
                        {duration(t.late_minutes)}
                        <span className="block text-xs text-muted-foreground">
                            {t.late_days} {t.late_days === 1 ? 'time' : 'times'}
                        </span>
                    </span>
                ) : (
                    '—'
                )}
            </TableCell>
            <TableCell className="text-right text-sm tabular-nums">
                {duration(t.undertime_minutes) || '—'}
            </TableCell>
            <TableCell className="text-right text-sm tabular-nums">
                {duration(t.overtime_minutes) || '—'}
                {pending > 0 && (
                    <span className="block text-xs text-sky-700 dark:text-sky-300">
                        {duration(pending)} awaiting
                    </span>
                )}
            </TableCell>
            <TableCell className="text-right text-sm font-medium tabular-nums">
                {duration(t.worked_minutes) || '0:00'}
            </TableCell>
            <TableCell>
                <div
                    className="flex justify-end gap-0.5"
                    onClick={(event) => event.stopPropagation()}
                    onKeyDown={(event) => event.stopPropagation()}
                >
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        asChild
                    >
                        <a
                            href={payrollRoutes.timeRecord(
                                person.id,
                                'pdf',
                                dates.from,
                                dates.to,
                            )}
                            target="_blank"
                            rel="noopener"
                            aria-label={`${person.name}’s time record as PDF`}
                            title="PDF, for signing"
                        >
                            <FileText className="size-4" />
                        </a>
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        asChild
                    >
                        <a
                            href={payrollRoutes.timeRecord(
                                person.id,
                                'xlsx',
                                dates.from,
                                dates.to,
                            )}
                            aria-label={`${person.name}’s time record as Excel`}
                            title="Excel"
                        >
                            <FileSpreadsheet className="size-4" />
                        </a>
                    </Button>
                </div>
            </TableCell>
        </TableRow>
    );
}

/** The period at a glance: a mark per day, coloured by what the day was. */
function PeriodStrip({ statuses }: { statuses: TimeRecordRow['statuses'] }) {
    const counted = statuses.filter((s) => s !== null);
    const summary = (
        ['absent', 'late', 'undertime', 'incomplete', 'on_leave'] as const
    )
        .map(
            (status) =>
                [status, counted.filter((s) => s === status).length] as const,
        )
        .filter(([, n]) => n > 0)
        .map(([status, n]) => `${n} ${DAY_STATUS_LABELS[status].toLowerCase()}`)
        .join(', ');

    return (
        <div
            className="flex max-w-80 flex-wrap gap-[3px]"
            role="img"
            aria-label={`${counted.length} days so far${summary ? `: ${summary}` : ''}`}
        >
            {statuses.map((status, i) => (
                <span
                    key={i}
                    title={status ? DAY_STATUS_LABELS[status] : 'Not yet'}
                    className={cn(
                        'h-3.5 w-1.5 rounded-[2px]',
                        status
                            ? STATUS_DOT[status]
                            : 'border border-dashed border-border',
                        status === 'day_off' && 'opacity-40',
                    )}
                />
            ))}
        </div>
    );
}

PayrollTimeRecords.layout = {
    breadcrumbs: [
        { title: 'Payroll', href: payrollRoutes.runs },
        { title: 'DTR', href: payrollRoutes.timeRecords },
    ],
};
