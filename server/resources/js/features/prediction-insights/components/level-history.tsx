import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { count, shortDate } from '../lib';
import type { HistoryPoint, Level } from '../types';

/**
 * One person's result at every check they were part of (ADR 0108): a row per group,
 * a dot per check, oldest on the left. Reading it needs no axis — a dot higher up
 * was a higher group — and a sentence says the same.
 */
export function LevelHistory<K extends string>({
    points,
    levels,
}: {
    points: HistoryPoint[];
    /** Lowest group first, as on the scale. */
    levels: readonly Level<K>[];
}) {
    if (points.length < 2) {
        return (
            <p className="text-sm text-muted-foreground">
                {points.length === 0
                    ? 'They were not part of any earlier check.'
                    : 'This is their first check. Their history starts with the next one.'}
            </p>
        );
    }

    const rows = [...levels].reverse();
    const labelOf = (tier: string) =>
        levels.find((l) => l.key === tier)?.label ?? tier;
    const latest = points.at(-1)!;
    const same = points.filter((p) => p.tier === latest.tier).length;
    // Thin out the dates so they never collide, always keeping the latest.
    const every = Math.ceil(points.length / 5);
    const columns = {
        gridTemplateColumns: `5.5rem repeat(${points.length}, minmax(0, 1fr))`,
    };

    return (
        <figure className="flex flex-col gap-3">
            <figcaption className="text-sm text-foreground/80">
                {count(points.length, 'check')} since {shortDate(points[0].at)}.{' '}
                {same === points.length
                    ? `${labelOf(latest.tier)} every time.`
                    : `${labelOf(latest.tier)} now, and in ${same} of the ${points.length}.`}
            </figcaption>

            <div className="grid items-center gap-y-0.5" style={columns}>
                {rows.map((level) => (
                    <div key={level.key} className="contents">
                        <span
                            className={cn(
                                'pr-2 text-xs',
                                level.key === latest.tier
                                    ? 'font-semibold'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {level.label}
                        </span>
                        {points.map((point, i) => (
                            <span
                                key={point.run}
                                className="relative flex h-9 items-center justify-center bg-muted/40"
                            >
                                {point.tier === level.key && (
                                    <Tooltip>
                                        <TooltipTrigger asChild>
                                            <span
                                                role="img"
                                                tabIndex={0}
                                                aria-label={`${shortDate(point.at)}: ${level.label}`}
                                                className="flex size-8 items-center justify-center rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            >
                                                <span
                                                    className={cn(
                                                        'rounded-full ring-2 ring-card',
                                                        level.fill,
                                                        i === points.length - 1
                                                            ? 'size-4'
                                                            : 'size-3',
                                                    )}
                                                />
                                            </span>
                                        </TooltipTrigger>
                                        <TooltipContent side="top">
                                            <p className="font-semibold">
                                                {level.label}
                                            </p>
                                            <p className="opacity-80">
                                                {shortDate(point.at)}, score{' '}
                                                {Math.round(point.score)}
                                            </p>
                                        </TooltipContent>
                                    </Tooltip>
                                )}
                            </span>
                        ))}
                    </div>
                ))}
                <span />
                {points.map((point, i) => {
                    const last = i === points.length - 1;
                    const shown =
                        last ||
                        (i % every === 0 && points.length - 1 - i >= every);

                    return (
                        <span
                            key={point.run}
                            className={cn(
                                'relative h-4 text-[11px] whitespace-nowrap text-muted-foreground tabular-nums',
                                last ? 'text-right' : 'text-left',
                            )}
                        >
                            {shown && (
                                <span
                                    className={cn(
                                        'absolute top-0',
                                        last ? 'right-0' : 'left-0',
                                    )}
                                >
                                    {monthYear(point.at)}
                                </span>
                            )}
                        </span>
                    );
                })}
            </div>
        </figure>
    );
}

function monthYear(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleDateString(undefined, {
              month: 'short',
              year: '2-digit',
          })
        : '';
}
