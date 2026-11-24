import { cn } from '@/lib/utils';
import { SIGN_STRENGTHS } from '../signs';
import type { Sign } from '../signs';

/**
 * Signs of how someone may be feeling, one line each (ADRs 0101, 0108): the feeling in
 * everyday words, what on the record hints at it, and how clear the hint is, in words
 * and three pips. The official indicator names are in "How we got this".
 */
export function SignList({ signs }: { signs: Sign[] }) {
    return (
        <ul className="flex flex-col divide-y divide-border rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
            {signs.map((sign) => (
                <li
                    key={sign.key}
                    className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2.5"
                >
                    <div className="min-w-0">
                        <p className="text-sm font-medium">{sign.label}</p>
                        <p className="text-sm text-muted-foreground">
                            {sign.detail}
                        </p>
                    </div>
                    <span className="inline-flex shrink-0 items-center gap-2 text-xs text-muted-foreground">
                        <span className="flex gap-0.5" aria-hidden>
                            {[1, 2, 3].map((pip) => (
                                <span
                                    key={pip}
                                    className={cn(
                                        'h-2 w-3 rounded-[2px]',
                                        pip <= sign.strength
                                            ? 'bg-amber-600'
                                            : 'bg-muted',
                                    )}
                                />
                            ))}
                        </span>
                        <span
                            className={cn(
                                'w-20',
                                sign.strength >= 2 &&
                                    'font-medium text-foreground',
                            )}
                        >
                            {SIGN_STRENGTHS[sign.strength]}
                        </span>
                    </span>
                </li>
            ))}
        </ul>
    );
}
