import { UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { wholePeople } from '../lib';

/**
 * A chance as ten people (ADR 0108). "36%" and "3.6 times the average" ask a reader to
 * do arithmetic; ten people with four of them coloured in do not. Each group takes its
 * share of the ten, and the caption says the same in words, so colour and counting
 * are never the only way to read it.
 */
export function OutOfTen({
    groups,
    children,
}: {
    /** The shares (0–1), in drawing order; what is left over is drawn empty. */
    groups: { key: string; share: number; fill: string }[];
    /** The same in words. */
    children: ReactNode;
}) {
    const counts = wholePeople(groups.map((g) => g.share));
    const marks = groups.flatMap((group, i) =>
        Array.from({ length: counts[i] }, () => group.fill),
    );

    return (
        <figure className="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:gap-4">
            <div className="flex shrink-0 gap-1" aria-hidden>
                {Array.from({ length: 10 }, (_, i) => (
                    <span
                        key={i}
                        className={cn(
                            'flex size-6 items-center justify-center rounded-full',
                            marks[i]
                                ? cn(marks[i], 'text-white')
                                : 'bg-muted text-muted-foreground/60',
                        )}
                    >
                        <UserRound className="size-3.5" />
                    </span>
                ))}
            </div>
            <figcaption className="text-sm leading-relaxed">
                {children}
            </figcaption>
        </figure>
    );
}
