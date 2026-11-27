import { Check, Pencil, Plus, Sparkles } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

/**
 * The building blocks every guided-setup step is laid out with (ADR 0110), so
 * the four steps read as one tool: what you have, what you can take
 * ready-made, and a way to write your own.
 */

/** A titled group inside a step: "Your scales", "Ready-made". */
export function Group({
    title,
    hint,
    action,
    tone = 'default',
    children,
}: {
    title: string;
    hint?: string;
    action?: ReactNode;
    /** `library` marks the ready-made group, so it never reads as yours. */
    tone?: 'default' | 'library';
    children: ReactNode;
}) {
    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-end justify-between gap-2">
                <div className="min-w-0">
                    <h3 className="flex items-center gap-1.5 text-sm font-semibold tracking-tight">
                        {tone === 'library' && (
                            <Sparkles className="size-3.5 text-[#0a8b91] dark:text-[#0ABFBF]" />
                        )}
                        {title}
                    </h3>
                    {hint && (
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            {hint}
                        </p>
                    )}
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

/** A record the company already has, or a ready-made one it could take. */
export function ItemCard({
    title,
    badges,
    description,
    meta,
    children,
    onEdit,
    action,
    muted = false,
    selected = false,
    className,
}: {
    title: ReactNode;
    badges?: ReactNode;
    description?: ReactNode;
    meta?: ReactNode;
    children?: ReactNode;
    onEdit?: () => void;
    action?: ReactNode;
    muted?: boolean;
    selected?: boolean;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex flex-col gap-2.5 rounded-xl border bg-card p-3.5 transition-colors',
                selected
                    ? 'border-[#0ABFBF] ring-1 ring-[#0ABFBF]/40'
                    : 'border-sidebar-border/70 dark:border-sidebar-border',
                muted && 'bg-muted/30',
                className,
            )}
        >
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <p className="text-sm font-semibold">{title}</p>
                        {badges}
                    </div>
                    {description && (
                        <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {onEdit && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-8 shrink-0"
                        onClick={onEdit}
                        aria-label="Edit"
                    >
                        <Pencil className="size-4" />
                    </Button>
                )}
            </div>
            {children}
            {(meta || action) && (
                <div className="mt-auto flex flex-wrap items-center justify-between gap-2">
                    <span className="text-[11px] text-muted-foreground tabular-nums">
                        {meta}
                    </span>
                    {action}
                </div>
            )}
        </div>
    );
}

export function Pill({
    children,
    tone = 'neutral',
}: {
    children: ReactNode;
    tone?: 'neutral' | 'brand' | 'warning';
}) {
    return (
        <span
            className={cn(
                'rounded-full border px-1.5 py-0.5 text-[10px] font-medium whitespace-nowrap',
                tone === 'brand' &&
                    'border-[#0ABFBF]/30 bg-[#0ABFBF]/10 text-[#0a8b91] dark:text-[#3fd6d6]',
                tone === 'warning' &&
                    'border-amber-300/60 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-400',
                tone === 'neutral' &&
                    'border-border bg-muted text-muted-foreground',
            )}
        >
            {children}
        </span>
    );
}

/** "Add" for a ready-made item, or a quiet "Added" once the company has it. */
export function AddButton({
    added,
    busy,
    disabled,
    label = 'Add',
    onClick,
}: {
    added: boolean;
    busy: boolean;
    disabled?: boolean;
    label?: string;
    onClick: () => void;
}) {
    if (added) {
        return (
            <span className="inline-flex items-center gap-1 text-xs font-medium text-emerald-600 dark:text-emerald-400">
                <Check className="size-3.5" />
                Added
            </span>
        );
    }

    return (
        <Button
            type="button"
            size="sm"
            variant="outline"
            className="h-8"
            onClick={onClick}
            disabled={busy || disabled}
        >
            {busy ? <Spinner /> : <Plus className="size-4" />}
            {label}
        </Button>
    );
}

/** The dashed "write your own" tile closing a list. */
export function CreateTile({
    title,
    description,
    onClick,
}: {
    title: string;
    description: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="flex min-h-[5.5rem] items-start gap-3 rounded-xl border border-dashed border-sidebar-border bg-muted/20 p-3.5 text-left transition-colors hover:border-[#0ABFBF]/50 hover:bg-[#0ABFBF]/[0.04] focus-visible:ring-2 focus-visible:ring-[#0ABFBF]/40 focus-visible:outline-none"
        >
            <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-background text-muted-foreground ring-1 ring-border">
                <Plus className="size-4" />
            </span>
            <span className="min-w-0">
                <span className="block text-sm font-semibold">{title}</span>
                <span className="mt-0.5 block text-xs leading-relaxed text-muted-foreground">
                    {description}
                </span>
            </span>
        </button>
    );
}

/** Nothing here yet, said once and kindly. */
export function EmptyNote({ children }: { children: ReactNode }) {
    return (
        <p className="rounded-xl border border-dashed border-sidebar-border/70 px-4 py-6 text-center text-sm text-muted-foreground dark:border-sidebar-border">
            {children}
        </p>
    );
}
