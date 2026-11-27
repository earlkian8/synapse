import type { ScaleLevel, ScaleType } from '@/features/performance/types';
import { cn } from '@/lib/utils';

type Props = {
    type: ScaleType;
    min: number;
    max: number;
    step: number;
    levels: ScaleLevel[] | null;
    className?: string;
};

/**
 * A rating scale drawn as the evaluator will meet it: the named levels in
 * order, the points they pick from, or the 0–100% track. "5 levels" tells HR
 * nothing about whether the scale suits them; seeing "Learning → Expert" does.
 */
export function ScalePreview({
    type,
    min,
    max,
    step,
    levels,
    className,
}: Props) {
    if (type === 'levels' && levels && levels.length > 0) {
        return (
            <ol
                className={cn('flex flex-wrap items-center gap-1', className)}
                aria-label="Levels, lowest first"
            >
                {levels.map((level, index) => (
                    <li
                        key={`${level.value}-${index}`}
                        title={level.description ?? undefined}
                        className="rounded-md border border-border bg-background px-1.5 py-0.5 text-[11px] font-medium"
                        style={{
                            // A quiet ramp from the first level to the last.
                            backgroundColor: `color-mix(in oklab, #0ABFBF ${Math.round(
                                (index / Math.max(levels.length - 1, 1)) * 22,
                            )}%, transparent)`,
                        }}
                    >
                        {level.label || `Level ${level.value}`}
                    </li>
                ))}
            </ol>
        );
    }

    if (type === 'percentage') {
        return (
            <div className={cn('space-y-1', className)} aria-hidden="true">
                <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                    <div className="h-full w-full bg-gradient-to-r from-[#0ABFBF]/15 to-[#0ABFBF]" />
                </div>
                <div className="flex justify-between text-[10px] text-muted-foreground tabular-nums">
                    <span>0%</span>
                    <span>50%</span>
                    <span>100%</span>
                </div>
            </div>
        );
    }

    const safeStep = step > 0 ? step : 1;
    const count = Math.floor((max - min) / safeStep) + 1;

    if (count > 0 && count <= 11) {
        const points = Array.from({ length: count }, (_, i) =>
            Number((min + i * safeStep).toFixed(2)),
        );

        return (
            <ol
                className={cn('flex flex-wrap items-center gap-1', className)}
                aria-label={`Points ${min} to ${max}`}
            >
                {points.map((point, index) => (
                    <li
                        key={point}
                        className="flex size-6 items-center justify-center rounded-md border border-border text-[11px] font-semibold tabular-nums"
                        style={{
                            backgroundColor: `color-mix(in oklab, #0ABFBF ${Math.round(
                                (index / Math.max(points.length - 1, 1)) * 22,
                            )}%, transparent)`,
                        }}
                    >
                        {point}
                    </li>
                ))}
            </ol>
        );
    }

    return (
        <p
            className={cn(
                'text-xs text-muted-foreground tabular-nums',
                className,
            )}
        >
            {min} – {max}, in steps of {safeStep}
        </p>
    );
}
