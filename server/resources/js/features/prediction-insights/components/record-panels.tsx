import {
    Award,
    DoorOpen,
    GraduationCap,
    Plane,
    TrendingUp,
} from 'lucide-react';
import type { ReactNode } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { capitalise, count, shortDate, yearsInWords } from '../lib';
import type { AttendanceMonth, PredictionContext } from '../types';
import { AppraisalColumns } from './appraisal-columns';

const OFFBOARDING_TYPES: Record<string, string> = {
    resignation: 'A resignation',
    termination: 'A termination',
    retirement: 'A retirement',
    end_of_contract: 'An end of contract',
};

const EMPLOYMENT_TYPES: Record<string, string> = {
    regular: 'Regular',
    probationary: 'Probationary',
    part_time: 'Part-time',
    contractual: 'Contractual',
};

/** A case already under way: the prediction is overtaken by events. */
export function OffboardingNotice({
    offboarding,
}: {
    offboarding: NonNullable<PredictionContext['offboarding']>;
}) {
    return (
        <div className="flex items-start gap-3 rounded-xl border border-sidebar-border/70 bg-muted/40 px-4 py-3 dark:border-sidebar-border">
            <DoorOpen className="mt-0.5 size-4 shrink-0 text-foreground/70" />
            <p className="text-sm">
                <span className="font-medium">
                    {OFFBOARDING_TYPES[offboarding.type] ?? 'An exit'} is
                    already in progress
                </span>
                {offboarding.notice_date
                    ? `, filed ${shortDate(offboarding.notice_date)}`
                    : ''}
                {offboarding.last_working_day
                    ? `; last working day ${shortDate(offboarding.last_working_day)}`
                    : ''}
                .
            </p>
        </div>
    );
}

/** A small titled panel in the Record tab. */
function Panel({
    title,
    icon: Icon,
    aside,
    children,
    className,
}: {
    title: string;
    icon?: typeof Award;
    aside?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'flex flex-col gap-2.5 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border',
                className,
            )}
        >
            <div className="flex items-baseline justify-between gap-3">
                <h3 className="flex items-center gap-1.5 text-sm font-semibold">
                    {Icon && (
                        <Icon className="size-3.5 text-muted-foreground" />
                    )}
                    {title}
                </h3>
                {aside && (
                    <span className="text-xs text-muted-foreground">
                        {aside}
                    </span>
                )}
            </div>
            {children}
        </section>
    );
}

/** A plain list of label → value pairs. */
function Facts({ rows }: { rows: [string, ReactNode][] }) {
    return (
        <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm">
            {rows.map(([label, value]) => (
                <div key={label} className="contents">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="text-right font-medium">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

function Quiet({ children }: { children: ReactNode }) {
    return <p className="text-sm text-muted-foreground">{children}</p>;
}

/**
 * Attendance month by month: a sentence for the six months, then one bar per month
 * for absences and one for late arrivals, each with its number under it, so a change
 * shows. Both rows share a scale, so two days absent and two lates look alike.
 */
export function AttendanceMonths({ months }: { months: AttendanceMonth[] }) {
    if (!months.some((m) => m.tracked > 0)) {
        return (
            <Panel title="Attendance, last 6 months">
                <Quiet>No attendance was recorded in the last 6 months.</Quiet>
            </Panel>
        );
    }

    const tracked = months.filter((m) => m.tracked > 0).length;
    const total = (key: 'absences' | 'lates' | 'overtime_hours') =>
        months.reduce((sum, m) => sum + m[key], 0);
    const absences = total('absences');
    const lates = total('lates');
    const overtime = Math.round(total('overtime_hours'));
    const summary = [
        absences === 0 ? 'never absent' : `absent ${count(absences, 'day')}`,
        lates === 0 ? 'never late' : `late ${count(lates, 'time')}`,
        ...(overtime > 0 ? [`${count(overtime, 'hour')} of overtime`] : []),
    ].join(', ');
    const max = Math.max(2, ...months.flatMap((m) => [m.absences, m.lates]));
    const rows = [
        {
            key: 'absences' as const,
            label: 'Days absent',
            words: (n: number) => `${count(n, 'day')} absent`,
        },
        {
            key: 'lates' as const,
            label: 'Times late',
            words: (n: number) => `late ${count(n, 'time')}`,
        },
    ];

    return (
        <Panel title="Attendance, last 6 months">
            <p className="text-sm text-foreground/80">
                {tracked < months.length
                    ? `In the ${count(tracked, 'month')} on record: ${summary}.`
                    : `${capitalise(summary)}.`}
            </p>
            <div className="grid grid-cols-[5.5rem_repeat(6,minmax(0,1fr))] items-end gap-x-1.5 gap-y-2">
                {rows.map((row) => (
                    <div key={row.key} className="contents">
                        <span className="self-center text-xs text-muted-foreground">
                            {row.label}
                        </span>
                        {months.map((m) => (
                            <Tooltip key={m.month}>
                                <TooltipTrigger asChild>
                                    <div
                                        role="img"
                                        tabIndex={0}
                                        aria-label={`${m.label}: ${m.tracked > 0 ? row.words(m[row.key]) : 'no record'}`}
                                        className="flex h-11 flex-col items-center justify-end gap-1 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    >
                                        <span
                                            className={cn(
                                                'w-full max-w-6 rounded-t-[3px]',
                                                m[row.key] > 0
                                                    ? 'bg-teal-600'
                                                    : 'bg-border',
                                            )}
                                            style={{
                                                height:
                                                    m[row.key] > 0
                                                        ? `${Math.max(4, (m[row.key] / max) * 26)}px`
                                                        : '2px',
                                            }}
                                        />
                                        <span className="text-xs leading-none tabular-nums">
                                            {m.tracked > 0 ? m[row.key] : '–'}
                                        </span>
                                    </div>
                                </TooltipTrigger>
                                <TooltipContent side="top">
                                    {m.label}:{' '}
                                    {m.tracked > 0
                                        ? row.words(m[row.key])
                                        : 'no record'}
                                </TooltipContent>
                            </Tooltip>
                        ))}
                    </div>
                ))}
                <span />
                {months.map((m) => (
                    <span
                        key={m.month}
                        className="text-center text-[11px] text-muted-foreground"
                    >
                        {m.label}
                    </span>
                ))}
            </div>
        </Panel>
    );
}

/**
 * Completed appraisals, oldest first, and the latest one part by part — which part of
 * the work went well, and which needs help.
 */
export function AppraisalPanel({
    appraisals,
    withoutResults = false,
}: {
    appraisals: NonNullable<PredictionContext['appraisals']>;
    /** Leave the results out (the Summary already shows them). */
    withoutResults?: boolean;
}) {
    const latest = appraisals.at(-1);

    if (!latest) {
        return (
            <Panel title="Appraisals" icon={TrendingUp}>
                <Quiet>No completed appraisal on record.</Quiet>
            </Panel>
        );
    }

    if (withoutResults && latest.sections.length === 0) {
        return null;
    }

    const lowest =
        latest.sections.length > 1
            ? latest.sections.reduce((a, b) => (b.percent < a.percent ? b : a))
            : null;

    return (
        <Panel
            title={
                withoutResults ? 'Latest appraisal, part by part' : 'Appraisals'
            }
            icon={TrendingUp}
        >
            {!withoutResults && (
                <AppraisalColumns
                    appraisals={appraisals.map((a) => ({
                        label: a.period,
                        rating: a.percent,
                    }))}
                />
            )}

            {latest.sections.length > 0 && (
                <div
                    className={cn(
                        'flex flex-col gap-2',
                        !withoutResults && 'border-t border-border pt-2.5',
                    )}
                >
                    {!withoutResults && (
                        <span className="text-xs text-muted-foreground">
                            The latest, part by part
                        </span>
                    )}
                    {latest.sections.map((s) => (
                        <div key={s.name} className="flex flex-col gap-1">
                            <div className="flex items-baseline justify-between gap-3 text-sm">
                                <span className="min-w-0 truncate">
                                    {s.name}
                                    {lowest?.name === s.name && (
                                        <span className="text-muted-foreground">
                                            {' '}
                                            (lowest)
                                        </span>
                                    )}
                                </span>
                                <span className="font-medium tabular-nums">
                                    {Math.round(s.percent)}%
                                </span>
                            </div>
                            <span className="h-1.5 overflow-hidden rounded-full bg-muted">
                                <span
                                    className={cn(
                                        'block h-full rounded-full',
                                        lowest?.name === s.name
                                            ? 'bg-amber-600'
                                            : 'bg-teal-600',
                                    )}
                                    style={{ width: `${s.percent}%` }}
                                />
                            </span>
                        </div>
                    ))}
                </div>
            )}
        </Panel>
    );
}

export function CareerPanel({
    employment,
    promotions,
}: {
    employment: PredictionContext['employment'];
    promotions: PredictionContext['promotions'];
}) {
    return (
        <Panel title="Employment">
            <Facts
                rows={[
                    [
                        'Type',
                        employment.employment_type
                            ? (EMPLOYMENT_TYPES[employment.employment_type] ??
                              employment.employment_type)
                            : '—',
                    ],
                    [
                        'Hired',
                        employment.hired_on
                            ? `${shortDate(employment.hired_on)}${employment.tenure_years === null ? '' : `, ${yearsInWords(employment.tenure_years)} ago`}`
                            : '—',
                    ],
                    ['Reports to', employment.manager ?? '—'],
                ]}
            />
            {promotions !== null && (
                <div className="flex flex-col gap-1 border-t border-border pt-2.5">
                    <span className="text-xs text-muted-foreground">
                        Promotions here
                    </span>
                    {promotions.length === 0 ? (
                        <Quiet>None on record.</Quiet>
                    ) : (
                        <ol className="flex flex-col gap-1">
                            {promotions.map((p, i) => (
                                <li
                                    key={`${p.effective_date}-${i}`}
                                    className="flex items-baseline justify-between gap-3 text-sm"
                                >
                                    <span>
                                        {p.from && p.to
                                            ? `${p.from} to ${p.to}`
                                            : (p.to ?? 'Promotion')}
                                    </span>
                                    <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                        {shortDate(p.effective_date)}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    )}
                </div>
            )}
        </Panel>
    );
}

export function LeavePanel({
    leave,
}: {
    leave: NonNullable<PredictionContext['leave']>;
}) {
    return (
        <Panel
            title="Leave, last 12 months"
            icon={Plane}
            aside={`${leave.days_12m} ${leave.days_12m === 1 ? 'day' : 'days'} taken`}
        >
            {leave.by_type.length === 0 ? (
                <Quiet>No approved leave taken.</Quiet>
            ) : (
                <Facts
                    rows={leave.by_type.map((t) => [
                        t.type,
                        `${t.days} ${t.days === 1 ? 'day' : 'days'}`,
                    ])}
                />
            )}
            {(leave.pending > 0 || leave.upcoming.length > 0) && (
                <div className="flex flex-col gap-1 border-t border-border pt-2.5 text-xs text-muted-foreground">
                    {leave.pending > 0 && (
                        <span>
                            {leave.pending}{' '}
                            {leave.pending === 1 ? 'request' : 'requests'}{' '}
                            waiting for a decision
                        </span>
                    )}
                    {leave.upcoming.map((u) => (
                        <span key={`${u.start}-${u.type}`}>
                            Booked: {u.type}, {shortDate(u.start)}
                            {u.end !== u.start ? `–${shortDate(u.end)}` : ''}
                        </span>
                    ))}
                </div>
            )}
        </Panel>
    );
}

export function TrainingPanel({
    training,
}: {
    training: NonNullable<PredictionContext['training']>;
}) {
    return (
        <Panel
            title="Training"
            icon={GraduationCap}
            aside={`${training.completed_12m} completed this year`}
        >
            {training.recent.length === 0 && training.current.length === 0 ? (
                <Quiet>No training in the last year.</Quiet>
            ) : (
                <ul className="flex flex-col gap-1 text-sm">
                    {training.current.map((t) => (
                        <li
                            key={`c-${t.program}`}
                            className="flex items-baseline justify-between gap-3"
                        >
                            <span className="truncate">{t.program}</span>
                            <span className="shrink-0 text-xs text-muted-foreground">
                                {t.status === 'requested'
                                    ? 'Requested'
                                    : 'Enrolled'}
                            </span>
                        </li>
                    ))}
                    {training.recent.map((t) => (
                        <li
                            key={`r-${t.program}-${t.completed_at}`}
                            className="flex items-baseline justify-between gap-3"
                        >
                            <span className="truncate">{t.program}</span>
                            <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                Completed {shortDate(t.completed_at)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

export function AwardsPanel({
    awards,
}: {
    awards: NonNullable<PredictionContext['awards']>;
}) {
    return (
        <Panel title="Recognition, last 2 years" icon={Award}>
            {awards.length === 0 ? (
                <Quiet>No awards on record.</Quiet>
            ) : (
                <ul className="flex flex-col gap-1 text-sm">
                    {awards.map((a, i) => (
                        <li
                            key={`${a.type}-${a.awarded_on}-${i}`}
                            className="flex items-baseline justify-between gap-3"
                        >
                            <span className="truncate">{a.type}</span>
                            <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                {shortDate(a.awarded_on)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

/**
 * The record around a result, as far as the viewer may see it: whichever of these the
 * context carries, laid out two to a row on wide screens.
 */
export function RecordPanels({
    context,
    appraisalsFirst = false,
}: {
    context: PredictionContext;
    /**
     * An appraisal-based surface: appraisals come before attendance, and without
     * their results, which the Summary already draws.
     */
    appraisalsFirst?: boolean;
}) {
    const attendance = context.attendance && (
        <AttendanceMonths key="attendance" months={context.attendance.months} />
    );
    const appraisals = context.appraisals && (
        <AppraisalPanel
            key="appraisals"
            appraisals={context.appraisals}
            withoutResults={appraisalsFirst}
        />
    );

    return (
        <div className="gap-3 md:columns-2 [&>*]:mb-3 [&>*]:break-inside-avoid">
            {appraisalsFirst
                ? [appraisals, attendance]
                : [attendance, appraisals]}
            <CareerPanel
                employment={context.employment}
                promotions={context.promotions}
            />
            {context.leave && <LeavePanel leave={context.leave} />}
            {context.training && <TrainingPanel training={context.training} />}
            {context.awards && <AwardsPanel awards={context.awards} />}
        </div>
    );
}
