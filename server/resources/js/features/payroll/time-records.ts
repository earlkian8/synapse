import type { DayStatus, DtrDay, DtrTime } from './types';

/**
 * How a daily time record (ADR 0122) reads on screen — the same words and
 * figures as the printed DTR, which the server writes from the same data.
 */

/** A day's status as the DTR names it (a day off is a "rest day" here). */
export const DAY_STATUS_LABELS: Record<DayStatus, string> = {
    present: 'Present',
    late: 'Late',
    undertime: 'Undertime',
    half_day: 'Half day',
    absent: 'Absent',
    on_leave: 'On leave',
    day_off: 'Rest day',
    holiday: 'Holiday',
    incomplete: 'Incomplete',
};

/** "8:05 AM" for a minute of the day, whichever day it falls on. */
export function twelveHour(minute: number): string {
    const m = ((minute % 1440) + 1440) % 1440;
    const hour = Math.floor(m / 60);
    const h12 = hour % 12 === 0 ? 12 : hour % 12;

    return `${h12}:${String(m % 60).padStart(2, '0')} ${hour < 12 ? 'AM' : 'PM'}`;
}

/** "8 AM", for the strip's ruler. */
export function hourLabel(minute: number): string {
    const hour = Math.floor((((minute % 1440) + 1440) % 1440) / 60);

    return `${hour % 12 === 0 ? 12 : hour % 12} ${hour < 12 ? 'AM' : 'PM'}`;
}

/** "8:05" for minutes worked, late or over; empty for none. */
export function duration(minutes: number): string {
    if (minutes <= 0) {
        return '';
    }

    return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`;
}

/** A DTR time as words, for a screen reader: "8:05 AM the next day". */
export function spokenTime(time: DtrTime): string {
    const day =
        time.day_offset > 0
            ? ' the next day'
            : time.day_offset < 0
              ? ' the day before'
              : '';

    return `${twelveHour(time.minute)}${day}`;
}

/**
 * The stretch of the day the strips are drawn over, the same for every row
 * of one person's record so the rows line up: whole hours around every shift
 * and every stretch worked, and at least 6 AM to 8 PM.
 */
export function stripWindow(days: DtrDay[]): { from: number; to: number } {
    let from = 6 * 60;
    let to = 20 * 60;

    for (const day of days) {
        for (const [start, end] of day.shift) {
            from = Math.min(from, start);
            to = Math.max(to, end);
        }

        for (const [start, end] of day.sessions) {
            from = Math.min(from, start);
            to = Math.max(to, end ?? start);
        }
    }

    return {
        from: Math.floor(from / 60) * 60,
        to: Math.ceil(to / 60) * 60,
    };
}

/** A minute's place along a window, as a percentage. */
export function along(
    minute: number,
    window: { from: number; to: number },
): number {
    const span = Math.max(1, window.to - window.from);

    return Math.min(100, Math.max(0, ((minute - window.from) / span) * 100));
}
