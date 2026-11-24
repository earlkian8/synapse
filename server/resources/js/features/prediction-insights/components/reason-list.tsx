import { ArrowDown, ArrowUp, Info } from 'lucide-react';
import { cn } from '@/lib/utils';
import { POLARITY } from '../lib';
import type { PlainReason } from '../types';

const STRENGTHS: Record<PlainReason['strength'], string> = {
    3: 'Big effect',
    2: 'Medium effect',
    1: 'Small effect',
};

/**
 * Why, as sentences (ADR 0108): what on the person's record pushes the result each
 * way, biggest first, with the size of each in words and three pips. A reason that
 * reads as odd says so, and says not to act on it alone — the system counts it, so
 * hiding it would be dishonest, and leaving it unexplained is what confused people.
 */
export function ReasonList({
    reasons,
    raisesTitle,
    lowersTitle,
    empty,
}: {
    reasons: PlainReason[];
    raisesTitle: string;
    lowersTitle: string;
    /** When nothing on record sets the person apart. */
    empty: string;
}) {
    const groups = [
        {
            title: raisesTitle,
            rows: reasons.filter((r) => r.effect === 'raises'),
        },
        {
            title: lowersTitle,
            rows: reasons.filter((r) => r.effect === 'lowers'),
        },
    ].filter((g) => g.rows.length > 0);

    if (groups.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <div className="flex flex-col gap-4">
            {groups.map((group) => (
                <div key={group.title} className="flex flex-col gap-1.5">
                    <h4 className="text-sm text-muted-foreground">
                        {group.title}
                    </h4>
                    <ul className="flex flex-col divide-y divide-border rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                        {group.rows.map((reason) => (
                            <ReasonRow key={reason.key} reason={reason} />
                        ))}
                    </ul>
                </div>
            ))}
        </div>
    );
}

function ReasonRow({ reason }: { reason: PlainReason }) {
    const ink = POLARITY[reason.favourable ? 'favourable' : 'unfavourable'].ink;
    const Arrow = reason.effect === 'raises' ? ArrowUp : ArrowDown;

    return (
        <li className="flex items-start gap-3 px-4 py-3">
            <Arrow className={cn('mt-0.5 size-4 shrink-0', ink)} aria-hidden />
            <div className="flex min-w-0 flex-1 flex-col gap-1">
                <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5">
                    <p className="text-sm font-medium">{reason.text}</p>
                    <Strength reason={reason} />
                </div>
                {reason.evidence && (
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {reason.evidence}
                    </p>
                )}
                {reason.caution && (
                    <p className="flex items-start gap-1.5 text-sm leading-relaxed text-muted-foreground">
                        <Info className="mt-0.5 size-3.5 shrink-0" />
                        {reason.caution}
                    </p>
                )}
            </div>
        </li>
    );
}

function Strength({ reason }: { reason: PlainReason }) {
    const fill =
        POLARITY[reason.favourable ? 'favourable' : 'unfavourable'].fill;

    return (
        <span className="inline-flex shrink-0 items-center gap-2 text-xs text-muted-foreground">
            <span className="flex gap-0.5" aria-hidden>
                {[1, 2, 3].map((pip) => (
                    <span
                        key={pip}
                        className={cn(
                            'h-2 w-3 rounded-[2px]',
                            pip <= reason.strength ? fill : 'bg-muted',
                        )}
                    />
                ))}
            </span>
            {STRENGTHS[reason.strength]}
        </span>
    );
}
