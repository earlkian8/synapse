import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { MOOD_WORDS } from '../constants';
import type { CheckInSlot, Rhythm } from '../types';
import { MoodFace } from './mood-face';

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

const OFF_WORDS: Record<NonNullable<CheckInSlot['off']>, string> = {
    rest_day: 'Rest day',
    holiday: 'Holiday',
    leave: 'On leave',
};

/**
 * One's own check-ins as a row of faces (ADR 0102, 0120), oldest first, at the
 * company's rhythm: twelve months, twelve weeks, eight quarters — or, under a daily
 * rhythm, the last four weeks as a calendar, a day that asked nothing (a rest day,
 * a holiday, leave) drawn apart from one that was missed. Choosing an answered
 * period opens what was told then. Only ever the person's own.
 */
export function MoodStrip({
    rhythm,
    slots,
    selected,
    onSelect,
}: {
    rhythm: Rhythm;
    slots: CheckInSlot[];
    selected: string | null;
    onSelect: (period: string) => void;
}) {
    const daily = rhythm === 'daily';
    const columns = daily ? 7 : slots.length;

    return (
        <div className="flex flex-col gap-1">
            {daily && (
                <div
                    className="grid gap-0.5 sm:gap-1"
                    style={{
                        gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))`,
                    }}
                    aria-hidden
                >
                    {WEEKDAYS.map((day) => (
                        <span
                            key={day}
                            className="text-center text-[10px] text-muted-foreground"
                        >
                            {day}
                        </span>
                    ))}
                </div>
            )}
            <ol
                className="grid gap-0.5 sm:gap-1"
                style={{
                    gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))`,
                }}
                aria-label="Your recent check-ins"
            >
                {slots.map((slot, index) => (
                    <Slot
                        key={slot.period}
                        slot={slot}
                        daily={daily}
                        year={
                            rhythm === 'monthly' || rhythm === 'quarterly'
                                ? newYear(slots, index)
                                : null
                        }
                        selected={selected === slot.period}
                        onSelect={onSelect}
                    />
                ))}
            </ol>
        </div>
    );
}

function Slot({
    slot,
    daily,
    year,
    selected,
    onSelect,
}: {
    slot: CheckInSlot;
    daily: boolean;
    /** The year, above the first period of each. */
    year: string | null;
    selected: boolean;
    onSelect: (period: string) => void;
}) {
    const answered = slot.status === 'answered' && slot.mood !== null;
    const quiet = slot.status === 'off' || slot.status === 'upcoming';

    return (
        <li className="flex flex-col items-center">
            {!daily && (
                <span
                    className={cn(
                        'mb-1 h-4 self-start text-[10px] text-muted-foreground tabular-nums',
                        year === null && 'invisible',
                    )}
                >
                    {year}
                </span>
            )}
            <Tooltip>
                <TooltipTrigger asChild>
                    <button
                        type="button"
                        onClick={() => answered && onSelect(slot.period)}
                        aria-disabled={!answered}
                        aria-pressed={answered ? selected : undefined}
                        aria-label={`${slot.title}: ${describe(slot)}`}
                        className={cn(
                            'flex w-full flex-col items-center gap-1 rounded-lg py-1.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            answered ? 'hover:bg-muted/60' : 'cursor-default',
                            selected && 'bg-muted',
                        )}
                    >
                        {quiet ? (
                            <span
                                className={cn(
                                    'flex items-center justify-center',
                                    daily
                                        ? 'size-6 sm:size-8'
                                        : 'size-6 sm:size-[38px]',
                                )}
                                aria-hidden
                            >
                                <span
                                    className={cn(
                                        'rounded-full',
                                        slot.status === 'off'
                                            ? 'h-0.5 w-3 bg-muted-foreground/40'
                                            : 'size-1.5 bg-muted',
                                    )}
                                />
                            </span>
                        ) : (
                            <MoodFace
                                mood={answered ? slot.mood : null}
                                size={daily ? 32 : 38}
                                className={
                                    daily
                                        ? 'size-6 sm:size-8'
                                        : 'size-6 sm:size-[38px]'
                                }
                                label=""
                            />
                        )}
                        <span
                            className={cn(
                                'text-[11px] tabular-nums',
                                selected
                                    ? 'font-semibold text-foreground'
                                    : 'text-muted-foreground',
                                slot.status === 'upcoming' && 'opacity-50',
                            )}
                        >
                            {slot.label}
                        </span>
                        <span
                            aria-hidden
                            className={cn(
                                'size-1 rounded-full',
                                slot.status === 'open'
                                    ? 'bg-foreground'
                                    : 'bg-transparent',
                            )}
                        />
                    </button>
                </TooltipTrigger>
                <TooltipContent side="top">
                    <p className="font-semibold">{describe(slot)}</p>
                    <p className="opacity-80">{slot.title}</p>
                </TooltipContent>
            </Tooltip>
        </li>
    );
}

/** What became of a period, in words. */
function describe(slot: CheckInSlot): string {
    switch (slot.status) {
        case 'answered':
            return slot.mood ? MOOD_WORDS[slot.mood - 1] : 'Checked in';
        case 'open':
            return 'Still to answer';
        case 'off':
            return slot.off ? OFF_WORDS[slot.off] : 'Nothing asked';
        case 'upcoming':
            return 'Not yet';
        default:
            return 'No check-in';
    }
}

/** The year when a period is the first of its year in the strip. */
function newYear(slots: CheckInSlot[], index: number): string | null {
    const year = slots[index].period.slice(0, 4);

    return index === 0 || slots[index - 1].period.slice(0, 4) !== year
        ? year
        : null;
}
