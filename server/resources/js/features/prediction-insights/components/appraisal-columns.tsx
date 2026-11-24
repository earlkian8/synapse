import { cn } from '@/lib/utils';

/** The most appraisals drawn; the older ones are in Performance. */
const SHOWN = 5;

/**
 * One person's appraisal results side by side (ADR 0108), oldest on the left, each
 * with its own number — and, where there is one, the next result as an outlined
 * column: what is expected, with the range it could land in, or what is needed to
 * move up. The latest, which the prediction rests on, is the solid one.
 */
export function AppraisalColumns({
    appraisals,
    next,
    actual,
}: {
    appraisals: { label: string | null; rating: number }[];
    /** The next result: expected (with how far it could reach), or needed. */
    next?: {
        label: string;
        rating: number;
        range?: { low: number; high: number } | null;
    } | null;
    /** What the next result turned out to be, once there is one. */
    actual?: number | null;
}) {
    const shown = appraisals.slice(-SHOWN);

    if (shown.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No completed appraisal on record.
            </p>
        );
    }

    return (
        <figure
            className="flex flex-col gap-2"
            aria-label={[
                ...shown.map(
                    (a) => `${a.label ?? 'Appraisal'} ${a.rating.toFixed(0)}%`,
                ),
                ...(next ? [`${next.label} ${next.rating.toFixed(0)}%`] : []),
            ].join(', ')}
        >
            <div className="flex h-40 items-end gap-3 border-b border-border px-1 sm:gap-5">
                {shown.map((appraisal, i) => (
                    <Column
                        key={`${appraisal.label}-${i}`}
                        value={appraisal.rating}
                        bar={
                            i === shown.length - 1
                                ? 'bg-teal-600'
                                : 'bg-foreground/25'
                        }
                        strong={i === shown.length - 1}
                    />
                ))}
                {next && (
                    <Column
                        value={next.rating}
                        bar="border-2 border-b-0 border-dashed border-teal-600 bg-teal-600/10"
                        strong
                        range={next.range}
                        actual={actual}
                    />
                )}
            </div>
            <div className="flex gap-3 px-1 sm:gap-5" aria-hidden>
                {shown.map((appraisal, i) => (
                    <Caption key={`${appraisal.label}-${i}`}>
                        {appraisal.label ?? 'Appraisal'}
                    </Caption>
                ))}
                {next && <Caption strong>{next.label}</Caption>}
            </div>
            {actual != null && (
                <p className="flex items-center gap-2 text-xs text-muted-foreground">
                    <span className="size-2.5 rotate-45 bg-foreground" />
                    What they actually got: {actual.toFixed(1)}%
                </p>
            )}
        </figure>
    );
}

/** Room above the tallest column for its number. */
function scale(rating: number): number {
    return Math.max(0, Math.min(100, rating)) * 0.86;
}

function Column({
    value,
    bar,
    strong = false,
    range,
    actual,
}: {
    value: number;
    bar: string;
    strong?: boolean;
    range?: { low: number; high: number } | null;
    actual?: number | null;
}) {
    return (
        <div className="relative flex h-full max-w-24 min-w-0 flex-1 flex-col items-center justify-end">
            <span
                className={cn(
                    'absolute w-full text-center text-sm tabular-nums',
                    strong ? 'font-semibold' : 'text-muted-foreground',
                )}
                style={{
                    bottom: `calc(${scale(range?.high ?? value)}% + 3px)`,
                }}
            >
                {Math.round(value)}%
            </span>
            <span
                className={cn('w-full max-w-14 rounded-t-[4px]', bar)}
                style={{ height: `${scale(value)}%` }}
            />
            {range && (
                <span
                    aria-hidden
                    className="absolute left-1/2 w-3 -translate-x-1/2 border-y-2 border-foreground/60 before:absolute before:inset-y-0 before:left-1/2 before:w-0.5 before:-translate-x-1/2 before:bg-foreground/60"
                    style={{
                        bottom: `${scale(range.low)}%`,
                        height: `${scale(range.high) - scale(range.low)}%`,
                    }}
                />
            )}
            {actual != null && (
                <span
                    aria-hidden
                    className="absolute left-1/2 z-10 size-3 -translate-x-1/2 translate-y-1/2 rotate-45 bg-foreground ring-2 ring-card"
                    style={{ bottom: `${scale(actual)}%` }}
                />
            )}
        </div>
    );
}

function Caption({
    children,
    strong = false,
}: {
    children: string;
    strong?: boolean;
}) {
    return (
        <span
            className={cn(
                'max-w-24 min-w-0 flex-1 text-center text-[11px] leading-tight break-words',
                strong ? 'font-medium' : 'text-muted-foreground',
            )}
        >
            {children}
        </span>
    );
}
