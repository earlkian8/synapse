import {
    CalendarClock,
    ChevronLeft,
    ChevronRight,
    FileSpreadsheet,
    FileText,
} from 'lucide-react';
import {
    Modal,
    ModalBody,
    ModalContent,
    ModalFooter,
    ModalHeader,
} from '@/components/modal';
import { PersonAvatar } from '@/components/person-avatar';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { payrollRoutes } from '../routes';
import {
    along,
    DAY_STATUS_LABELS,
    duration,
    hourLabel,
    spokenTime,
    stripWindow,
    twelveHour,
} from '../time-records';
import type { DtrDay, DtrTime, TimeRecordCard } from '../types';

/**
 * One person's daily time record for the period (ADR 0122), laid out as the
 * paper is — the morning's and the afternoon's arrival and departure, then the
 * hours — with a strip beside each day that draws when they were on the clock
 * against the shift, so a short day or a long one shows before it is read.
 * The arrows step through the people on the page.
 */
export function TimeRecordDialog({
    card,
    period,
    open,
    previous,
    next,
    onOpenChange,
    onStep,
}: {
    card: TimeRecordCard | null;
    period: { from: string; to: string; label: string };
    open: boolean;
    previous: number | null;
    next: number | null;
    onOpenChange: (open: boolean) => void;
    onStep: (employeeId: number) => void;
}) {
    if (!card) {
        return null;
    }

    const person = card.employee;
    const hours = stripWindow(card.days);

    return (
        <Modal open={open} onOpenChange={onOpenChange}>
            <ModalContent size="3xl">
                <ModalHeader
                    icon={
                        <PersonAvatar
                            name={person.name}
                            initials={person.initials}
                            photo={person.photo}
                            className="size-10"
                        />
                    }
                    title={person.name}
                    description={
                        [person.employee_no, person.position, person.department]
                            .filter(Boolean)
                            .join(', ') || 'Daily time record'
                    }
                    meta={
                        <>
                            <span className="inline-flex items-center gap-1.5 text-xs font-medium">
                                <CalendarClock className="size-3.5 text-[#0ABFBF]" />
                                {period.label}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {card.schedule
                                    ? `Regular hours ${card.schedule}`
                                    : 'No shift set'}
                            </span>
                            {card.timezone && (
                                <span className="text-xs text-muted-foreground">
                                    Times on the {card.timezone} clock
                                </span>
                            )}
                        </>
                    }
                />

                <ModalBody className="space-y-5">
                    <Totals card={card} />

                    <div className="overflow-x-auto rounded-lg border border-border">
                        <table className="w-full min-w-[60rem] border-collapse text-sm">
                            <caption className="sr-only">
                                Daily time record of {person.name},{' '}
                                {period.label}
                            </caption>
                            <thead className="bg-muted/40 text-xs text-muted-foreground">
                                <tr className="border-b border-border">
                                    <th
                                        rowSpan={2}
                                        scope="col"
                                        className="w-20 px-3 text-left font-medium"
                                    >
                                        Day
                                    </th>
                                    <th
                                        colSpan={2}
                                        scope="colgroup"
                                        className="border-l border-border px-2 pt-2 pb-1 text-center font-semibold text-foreground"
                                    >
                                        Morning
                                    </th>
                                    <th
                                        colSpan={2}
                                        scope="colgroup"
                                        className="border-l border-border px-2 pt-2 pb-1 text-center font-semibold text-foreground"
                                    >
                                        Afternoon
                                    </th>
                                    <th
                                        rowSpan={2}
                                        scope="col"
                                        className="w-44 border-l border-border px-3 align-bottom font-medium"
                                    >
                                        <Ruler hours={hours} />
                                    </th>
                                    <th
                                        colSpan={4}
                                        scope="colgroup"
                                        className="border-l border-border px-2 pt-2 pb-1 text-center font-semibold text-foreground"
                                    >
                                        Hours and minutes
                                    </th>
                                    <th
                                        rowSpan={2}
                                        scope="col"
                                        className="border-l border-border px-3 text-left font-medium"
                                    >
                                        Remarks
                                    </th>
                                </tr>
                                <tr className="border-b border-border">
                                    {[
                                        'Arrival',
                                        'Departure',
                                        'Arrival',
                                        'Departure',
                                    ].map((label, i) => (
                                        <th
                                            key={i}
                                            scope="col"
                                            className={cn(
                                                'px-2 pb-2 text-right font-medium',
                                                i % 2 === 0 &&
                                                    'border-l border-border',
                                            )}
                                        >
                                            {label}
                                        </th>
                                    ))}
                                    {['Worked', 'Late', 'Under', 'Over'].map(
                                        (label, i) => (
                                            <th
                                                key={label}
                                                scope="col"
                                                className={cn(
                                                    'px-2 pb-2 text-right font-medium',
                                                    i === 0 &&
                                                        'border-l border-border',
                                                )}
                                            >
                                                {label}
                                            </th>
                                        ),
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {card.days.map((day) => (
                                    <DayRow
                                        key={day.date}
                                        day={day}
                                        hours={hours}
                                    />
                                ))}
                            </tbody>
                            <tfoot className="border-t-2 border-[#0F2044]/70 bg-muted/40 font-semibold dark:border-slate-400/60">
                                <tr>
                                    <td colSpan={6} className="px-3 py-2">
                                        Total
                                    </td>
                                    {(
                                        [
                                            'worked_minutes',
                                            'late_minutes',
                                            'undertime_minutes',
                                            'overtime_minutes',
                                        ] as const
                                    ).map((key, i) => (
                                        <td
                                            key={key}
                                            className={cn(
                                                'px-2 py-2 text-right tabular-nums',
                                                i === 0 &&
                                                    'border-l border-border',
                                            )}
                                        >
                                            {duration(card.totals[key]) ||
                                                '0:00'}
                                        </td>
                                    ))}
                                    <td className="border-l border-border" />
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <p className="text-xs text-muted-foreground">
                        Morning and afternoon are the two halves of the shift,
                        split at its lunch break, or at noon when there is no
                        shift. The strip draws the time on the clock against the
                        shift, which is outlined. Worked, late, undertime and
                        overtime are as attendance recorded them, and are what
                        the payroll reads.
                    </p>
                </ModalBody>

                <ModalFooter className="justify-between">
                    <div className="flex items-center gap-1">
                        <Button
                            variant="outline"
                            size="icon"
                            className="size-8"
                            disabled={previous === null}
                            onClick={() =>
                                previous !== null && onStep(previous)
                            }
                            aria-label="Previous person"
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            className="size-8"
                            disabled={next === null}
                            onClick={() => next !== null && onStep(next)}
                            aria-label="Next person"
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={payrollRoutes.timeRecord(
                                    person.id,
                                    'xlsx',
                                    period.from,
                                    period.to,
                                )}
                            >
                                <FileSpreadsheet className="size-4" />
                                Excel
                            </a>
                        </Button>
                        <Button size="sm" asChild>
                            <a
                                href={payrollRoutes.timeRecord(
                                    person.id,
                                    'pdf',
                                    period.from,
                                    period.to,
                                )}
                                target="_blank"
                                rel="noopener"
                            >
                                <FileText className="size-4" />
                                PDF, for signing
                            </a>
                        </Button>
                    </div>
                </ModalFooter>
            </ModalContent>
        </Modal>
    );
}

/** The period's sums, read left to right like the foot of the paper. */
function Totals({ card }: { card: TimeRecordCard }) {
    const t = card.totals;
    const pendingOvertime = t.overtime_minutes - t.approved_overtime_minutes;

    const figures: {
        label: string;
        value: string;
        hint?: string;
        tone?: 'rose' | 'amber';
    }[] = [
        {
            label: 'Present',
            value: String(t.days_present),
            hint: t.days_present === 1 ? 'day' : 'days',
        },
        {
            label: 'Absent',
            value: String(t.absences),
            hint: t.absences === 1 ? 'day' : 'days',
            tone: t.absences > 0 ? 'rose' : undefined,
        },
        {
            label: 'On leave',
            value: String(t.leave_days),
            hint: t.leave_days === 1 ? 'day' : 'days',
        },
        {
            label: 'Late',
            value: duration(t.late_minutes) || '0:00',
            hint:
                t.late_days > 0
                    ? `${t.late_days} ${t.late_days === 1 ? 'time' : 'times'}`
                    : undefined,
            tone: t.late_minutes > 0 ? 'amber' : undefined,
        },
        {
            label: 'Undertime',
            value: duration(t.undertime_minutes) || '0:00',
            tone: t.undertime_minutes > 0 ? 'amber' : undefined,
        },
        {
            label: 'Overtime approved',
            value: duration(t.approved_overtime_minutes) || '0:00',
            hint:
                pendingOvertime > 0
                    ? `${duration(pendingOvertime)} awaiting`
                    : undefined,
        },
        {
            label: 'Worked',
            value: duration(t.worked_minutes) || '0:00',
        },
    ];

    return (
        <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-border bg-border sm:grid-cols-4 lg:grid-cols-7">
            {figures.map((figure, i) => (
                <div
                    key={figure.label}
                    className={cn(
                        'bg-card px-3 py-2.5',
                        // Seven figures: the last one, Worked, fills the row
                        // on two and four columns.
                        i === figures.length - 1 && 'col-span-2 lg:col-span-1',
                    )}
                >
                    <dt className="text-xs text-muted-foreground">
                        {figure.label}
                    </dt>
                    <dd
                        className={cn(
                            'text-lg leading-tight font-semibold tracking-tight tabular-nums',
                            figure.tone === 'rose' &&
                                'text-rose-600 dark:text-rose-400',
                            figure.tone === 'amber' &&
                                'text-amber-700 dark:text-amber-300',
                        )}
                    >
                        {figure.value}
                        {figure.hint && (
                            <span className="ml-1 text-xs font-normal text-muted-foreground">
                                {figure.hint}
                            </span>
                        )}
                    </dd>
                </div>
            ))}
            {t.incomplete_days > 0 && (
                <p className="col-span-full bg-amber-500/10 px-3 py-1.5 text-xs text-amber-800 dark:text-amber-200">
                    {t.incomplete_days}{' '}
                    {t.incomplete_days === 1 ? 'day has' : 'days have'} no
                    clock-out. Payroll pays them as worked; correct the day in
                    Attendance if it was not.
                </p>
            )}
        </dl>
    );
}

function DayRow({
    day,
    hours,
}: {
    day: DtrDay;
    hours: { from: number; to: number };
}) {
    const off = day.status === 'day_off' || day.status === 'holiday';
    const pending = day.overtime_minutes - day.approved_overtime_minutes;

    return (
        <tr
            className={cn(
                'border-b border-border/70 last:border-b-0',
                off && 'bg-muted/50 text-muted-foreground',
                day.is_future && 'text-muted-foreground/60',
            )}
        >
            <th
                scope="row"
                className="px-3 py-1.5 text-left font-medium whitespace-nowrap"
            >
                <span className="inline-block w-5 text-right tabular-nums">
                    {day.day}
                </span>{' '}
                <span className="text-xs font-normal text-muted-foreground">
                    {day.weekday}
                </span>
            </th>
            <TimeCell time={day.times.am_in} first />
            <TimeCell time={day.times.am_out} />
            <TimeCell time={day.times.pm_in} first />
            <TimeCell time={day.times.pm_out} />
            <td className="border-l border-border px-3 py-1.5">
                <DayStrip day={day} hours={hours} />
            </td>
            <td className="border-l border-border px-2 py-1.5 text-right tabular-nums">
                {duration(day.worked_minutes)}
            </td>
            <td
                className={cn(
                    'px-2 py-1.5 text-right tabular-nums',
                    day.late_minutes > 0 &&
                        'text-amber-700 dark:text-amber-300',
                )}
            >
                {duration(day.late_minutes)}
            </td>
            <td
                className={cn(
                    'px-2 py-1.5 text-right tabular-nums',
                    day.undertime_minutes > 0 &&
                        'text-amber-700 dark:text-amber-300',
                )}
            >
                {duration(day.undertime_minutes)}
            </td>
            <td
                className="px-2 py-1.5 text-right tabular-nums"
                title={
                    pending > 0
                        ? `${duration(day.approved_overtime_minutes) || '0:00'} approved`
                        : undefined
                }
            >
                {duration(day.overtime_minutes)}
                {pending > 0 && (
                    <span
                        className="ml-1 inline-block size-1.5 rounded-full bg-amber-500 align-middle"
                        aria-label="awaiting approval"
                    />
                )}
            </td>
            <td
                className={cn(
                    'border-l border-border px-3 py-1.5 text-xs',
                    day.status === 'absent' &&
                        'font-medium text-rose-600 dark:text-rose-400',
                )}
            >
                {day.is_future
                    ? 'Not yet'
                    : day.remarks ||
                      (day.status && day.status !== 'present'
                          ? DAY_STATUS_LABELS[day.status]
                          : '')}
            </td>
        </tr>
    );
}

function TimeCell({ time, first }: { time: DtrTime | null; first?: boolean }) {
    return (
        <td
            className={cn(
                'px-2 py-1.5 text-right whitespace-nowrap tabular-nums',
                first && 'border-l border-border',
            )}
        >
            {time && (
                <span aria-label={spokenTime(time)}>
                    {twelveHour(time.minute)}
                    {time.day_offset !== 0 && (
                        <sup className="ml-0.5 text-[10px] text-muted-foreground">
                            {time.day_offset > 0 ? '+' : '−'}
                            {Math.abs(time.day_offset)}
                        </sup>
                    )}
                </span>
            )}
        </td>
    );
}

/**
 * When the day was on the clock (solid) against its shift (outlined). A stretch
 * with no clock-out fades out where it was last seen.
 */
function DayStrip({
    day,
    hours,
}: {
    day: DtrDay;
    hours: { from: number; to: number };
}) {
    return (
        <div aria-hidden className="relative h-4">
            <div className="absolute inset-x-0 top-1/2 h-px -translate-y-1/2 bg-border" />
            {day.shift.map(([start, end]) => (
                <span
                    key={`s-${start}`}
                    className="absolute top-0 h-4 rounded-[3px] border border-dashed border-[#0F2044]/35 bg-[#0F2044]/[0.04] dark:border-slate-300/40 dark:bg-slate-300/5"
                    style={{
                        left: `${along(start, hours)}%`,
                        width: `${along(end, hours) - along(start, hours)}%`,
                    }}
                />
            ))}
            {day.sessions.map(([start, end]) => {
                const open = end === null;
                const stop = end ?? Math.min(start + 60, hours.to);

                return (
                    <span
                        key={`w-${start}`}
                        className={cn(
                            'absolute top-1/2 h-2 -translate-y-1/2 rounded-full',
                            open
                                ? 'bg-gradient-to-r from-amber-500 to-amber-500/0'
                                : 'bg-[#0F2044] dark:bg-[#0ABFBF]',
                        )}
                        style={{
                            left: `${along(start, hours)}%`,
                            width: `${Math.max(0.8, along(stop, hours) - along(start, hours))}%`,
                        }}
                    />
                );
            })}
        </div>
    );
}

/** The hours along the strip's column, at its ends and midway. */
function Ruler({ hours }: { hours: { from: number; to: number } }) {
    const middle = Math.round((hours.from + hours.to) / 120) * 60;

    return (
        <div
            aria-hidden
            className="relative h-4 text-[10px] font-normal text-muted-foreground"
        >
            <span className="absolute left-0">{hourLabel(hours.from)}</span>
            <span
                className="absolute -translate-x-1/2"
                style={{ left: `${along(middle, hours)}%` }}
            >
                {hourLabel(middle)}
            </span>
            <span className="absolute right-0">{hourLabel(hours.to)}</span>
        </div>
    );
}
