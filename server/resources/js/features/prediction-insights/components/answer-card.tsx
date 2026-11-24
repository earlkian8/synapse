import { DoorOpen } from 'lucide-react';
import type { ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import type { Verdict } from '../types';

const TONES: Record<Verdict['tone'], { panel: string; chip: string }> = {
    urgent: {
        panel: 'border-rose-500/30 bg-rose-500/[0.04]',
        chip: 'bg-rose-600 text-white',
    },
    watch: {
        panel: 'border-amber-500/40 bg-amber-500/[0.05]',
        chip: 'bg-amber-500/20 text-amber-900 dark:text-amber-200',
    },
    calm: {
        panel: 'border-sidebar-border/70 bg-muted/30 dark:border-sidebar-border',
        chip: 'bg-muted text-foreground/80',
    },
    positive: {
        panel: 'border-teal-600/30 bg-teal-600/[0.05]',
        chip: 'bg-teal-700 text-white',
    },
    closed: {
        panel: 'border-sidebar-border/70 bg-muted/40 dark:border-sidebar-border',
        chip: 'bg-foreground/10 text-foreground',
    },
};

/**
 * The answer, first (ADR 0108): what to do in two or three words, the reading in one
 * sentence, what it rests on in another, and the person standing on the scale. The
 * number behind it is there for whoever wants it, small, and worked out in full one
 * tab away.
 */
export function AnswerCard({
    verdict,
    meaning,
    score,
    badge,
    scale,
    children,
}: {
    /** Null while the record it weighs is still loading. */
    verdict: Verdict | null;
    /** What being in this group means, in a sentence. */
    meaning: ReactNode;
    /** The number behind it, e.g. "74 / 100". */
    score: ReactNode;
    badge: ReactNode;
    scale: ReactNode;
    /** Anything else the answer rests on (a chance as ten people). */
    children?: ReactNode;
}) {
    return (
        <section
            aria-label="The result"
            className={cn(
                'flex flex-col gap-4 rounded-xl border px-4 py-4 sm:px-5',
                TONES[verdict?.tone ?? 'calm'].panel,
            )}
        >
            <div className="flex flex-wrap items-center gap-2">
                {verdict ? (
                    <span
                        className={cn(
                            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold',
                            TONES[verdict.tone].chip,
                        )}
                    >
                        {verdict.tone === 'closed' && (
                            <DoorOpen className="size-3.5" />
                        )}
                        {verdict.label}
                    </span>
                ) : (
                    <Skeleton className="h-6 w-28 rounded-full" />
                )}
                {badge}
                <span className="ml-auto text-xs text-foreground/70 tabular-nums">
                    {score}
                </span>
            </div>

            <div className="flex flex-col gap-1.5">
                {verdict ? (
                    <p className="text-lg leading-snug font-semibold tracking-tight text-pretty">
                        {verdict.headline}
                    </p>
                ) : (
                    <Skeleton className="h-6 w-4/5" />
                )}
                <p className="text-sm leading-relaxed text-foreground/80">
                    {meaning}
                </p>
            </div>

            {scale}

            {children}

            {verdict && verdict.notes.length > 0 && (
                <ul className="flex flex-col gap-1 border-t border-foreground/10 pt-3">
                    {verdict.notes.map((note) => (
                        <li
                            key={note}
                            className="text-sm leading-relaxed text-foreground/80"
                        >
                            {note}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
