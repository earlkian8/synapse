import { ArrowDown, ArrowUp, Minus } from 'lucide-react';
import { POLARITY } from '@/features/prediction-insights/lib';
import { cn } from '@/lib/utils';
import type { Help } from '../brief';
import type { RiskTier } from '../types';
import { RiskBadge } from './risk-badge';

const EFFECTS: Record<
    Help['effect'],
    { icon: typeof Minus; ink: string; words: string }
> = {
    helps: {
        icon: ArrowDown,
        ink: POLARITY.favourable.ink,
        words: 'Would lower the risk',
    },
    'no-difference': {
        icon: Minus,
        ink: 'text-muted-foreground',
        words: 'Would make little difference',
    },
    hurts: {
        icon: ArrowUp,
        ink: POLARITY.unfavourable.ink,
        words: 'Would not help',
    },
};

/**
 * What HR could change, and what the system says it would do (ADRs 0099, 0108), in
 * words. A change that would not help is listed too: knowing that a promotion alone
 * would not settle someone is worth as much as knowing what would.
 */
export function HelpList({
    changes,
    current,
}: {
    changes: Help[];
    current: RiskTier;
}) {
    return (
        <ul className="flex flex-col divide-y divide-border rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
            {changes.map((change) => {
                const effect = EFFECTS[change.effect];

                return (
                    <li
                        key={change.key}
                        className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2.5"
                    >
                        <span className="text-sm font-medium">
                            {change.title}
                        </span>
                        <span className="inline-flex items-center gap-2 text-sm text-foreground/80">
                            <effect.icon
                                className={cn('size-4 shrink-0', effect.ink)}
                                aria-hidden
                            />
                            {effect.words}
                            {change.effect !== 'no-difference' &&
                                change.tier !== current && (
                                    <>
                                        {' to '}
                                        <RiskBadge tier={change.tier} />
                                    </>
                                )}
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}
