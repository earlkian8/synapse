import { useState } from 'react';
import { cn } from '@/lib/utils';
import { DEDUCTION_GROUPS, money } from '../constants';
import type { Breakdown } from '../types';

/**
 * The categorical slots, in a fixed order that passes the colour checks in both
 * themes (validated: adjacent CVD ΔE ≥ 13 light / 14 dark). Net pay takes the
 * brand teal; the four kinds of deduction follow. `ink` is the label colour a
 * block's share is printed in, chosen for contrast on that fill.
 */
const SLOTS = [
    {
        fill: 'bg-[#0a9a9a] dark:bg-[#0aa8a8]',
        ink: 'text-white',
        swatch: 'bg-[#0a9a9a] dark:bg-[#0aa8a8]',
    },
    {
        fill: 'bg-[#f47230] dark:bg-[#e76624]',
        ink: 'text-[#1a1a1a]',
        swatch: 'bg-[#f47230] dark:bg-[#e76624]',
    },
    {
        fill: 'bg-[#6a4ce2] dark:bg-[#9887ef]',
        ink: 'text-white dark:text-[#1a1a1a]',
        swatch: 'bg-[#6a4ce2] dark:bg-[#9887ef]',
    },
    {
        fill: 'bg-[#f2a600] dark:bg-[#d28e05]',
        ink: 'text-[#1a1a1a]',
        swatch: 'bg-[#f2a600] dark:bg-[#d28e05]',
    },
    {
        fill: 'bg-[#ee7fac] dark:bg-[#e24d8b]',
        ink: 'text-[#1a1a1a]',
        swatch: 'bg-[#ee7fac] dark:bg-[#e24d8b]',
    },
] as const;

type Part = { key: string; label: string; amount: number; slot: number };

/** The parts of gross pay: what reaches people, then each kind of deduction. */
export function compositionParts(net: number, breakdown: Breakdown): Part[] {
    const sum = (categories: string[]) =>
        breakdown.deductions
            .filter((d) => categories.includes(d.category))
            .reduce((total, d) => total + d.amount, 0);

    return [
        { key: 'net', label: 'Net pay', amount: Math.max(0, net), slot: 0 },
        ...DEDUCTION_GROUPS.map((group, index) => ({
            key: group.key,
            label: group.label,
            amount: sum(group.categories),
            slot: index + 1,
        })),
    ];
}

/**
 * Where a run's gross pay goes, as one tall segmented bar: net pay, then the
 * contributions, tax, loans and other deductions taken from it. Each block
 * prints its share when it has room; hovering or focusing a block names it in
 * the readout; the legend below lists every part with its amount, so nothing
 * rests on colour alone.
 */
export function CompositionBar({
    gross,
    net,
    breakdown,
}: {
    gross: number;
    net: number;
    breakdown: Breakdown;
}) {
    const parts = compositionParts(net, breakdown);
    const total = parts.reduce((sum, part) => sum + part.amount, 0);
    const [active, setActive] = useState<string | null>(null);
    const focused = parts.find((part) => part.key === active) ?? null;

    if (total <= 0) {
        return (
            <div className="flex h-7 items-center justify-center rounded border border-dashed border-border text-xs text-muted-foreground">
                Nothing paid in this run
            </div>
        );
    }

    const share = (value: number) => (value / total) * 100;
    const shown = parts.filter((part) => part.amount > 0);

    return (
        <div className="space-y-2.5">
            <div
                role="list"
                aria-label={`Where gross pay of ${money(gross)} goes`}
                className="flex h-7 w-full gap-0.5"
                onMouseLeave={() => setActive(null)}
            >
                {shown.map((part) => {
                    const pct = share(part.amount);

                    return (
                        <span
                            key={part.key}
                            role="listitem"
                            tabIndex={0}
                            aria-label={`${part.label}: ${money(part.amount)}, ${pct.toFixed(1)}%`}
                            onMouseEnter={() => setActive(part.key)}
                            onFocus={() => setActive(part.key)}
                            onBlur={() => setActive(null)}
                            style={{ width: `${pct}%` }}
                            className={cn(
                                'relative flex min-w-[3px] items-center overflow-hidden rounded px-2 text-xs font-semibold tabular-nums transition-opacity outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1',
                                SLOTS[part.slot].fill,
                                SLOTS[part.slot].ink,
                                active && active !== part.key && 'opacity-45',
                            )}
                        >
                            {pct >= 7 && `${Math.round(pct)}%`}
                        </span>
                    );
                })}
            </div>

            <div
                className="min-h-5 text-xs text-muted-foreground"
                aria-live="polite"
            >
                {focused ? (
                    <span>
                        <span className="font-medium text-foreground">
                            {focused.label}
                        </span>{' '}
                        {money(focused.amount)},{' '}
                        {share(focused.amount).toFixed(1)}% of gross pay
                    </span>
                ) : (
                    <span>
                        Of every peso of gross pay, what reaches people and what
                        is taken from it.
                    </span>
                )}
            </div>

            <ul className="grid grid-cols-1 gap-x-5 gap-y-1.5 sm:grid-cols-2 xl:grid-cols-3">
                {parts.map((part) => (
                    <li
                        key={part.key}
                        className={cn(
                            'flex items-center gap-2 text-sm',
                            part.amount <= 0 && 'opacity-50',
                        )}
                        onMouseEnter={() =>
                            part.amount > 0 && setActive(part.key)
                        }
                        onMouseLeave={() => setActive(null)}
                    >
                        <span
                            aria-hidden
                            className={cn(
                                'size-2.5 shrink-0 rounded-sm',
                                SLOTS[part.slot].swatch,
                            )}
                        />
                        <span className="min-w-0 flex-1 truncate text-muted-foreground">
                            {part.label}
                        </span>
                        <span className="font-medium tabular-nums">
                            {money(part.amount)}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
