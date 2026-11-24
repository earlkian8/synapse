import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { cn } from '@/lib/utils';
import { SURFACE_ORDER, SURFACES } from '../surfaces';
import type { Signal, Surface } from '../types';
import { personHref } from '../use-prediction-context';

/**
 * The person's latest result on the other predictive screens, one line each and in
 * words — a risk is read differently for someone who is also ready for promotion.
 * Each opens the person there. Screens the viewer may not open are not sent, so they
 * are simply not shown.
 */
export function OtherPredictions({
    signals,
    employeeId,
}: {
    signals: Partial<Record<Surface, Signal | null>>;
    employeeId: number;
}) {
    const shown = SURFACE_ORDER.filter((s) => s in signals);

    if (shown.length === 0) {
        return null;
    }

    return (
        <ul className="flex flex-col divide-y divide-border overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
            {shown.map((surface) => {
                const signal = signals[surface] ?? null;
                const meta = SURFACES[surface];

                return (
                    <li key={surface}>
                        {signal === null ? (
                            <div className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                                <span>{meta.name}</span>
                                <span className="text-muted-foreground">
                                    No result yet
                                </span>
                            </div>
                        ) : (
                            <Link
                                href={personHref(surface, employeeId)}
                                className="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none"
                            >
                                <span className="min-w-0 flex-1">
                                    {meta.name}
                                </span>
                                <span
                                    className={cn(
                                        'inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium',
                                        meta.styles[signal.tier],
                                    )}
                                >
                                    {meta.labels[signal.tier] ?? signal.tier}
                                </span>
                                <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                            </Link>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
