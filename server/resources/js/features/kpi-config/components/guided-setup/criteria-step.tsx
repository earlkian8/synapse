import { Check, Pencil } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { kpiConfigRoutes } from '../../routes';
import { CreateTile, EmptyNote, Group, Pill } from './parts';
import type { StepProps } from './types';
import { useQuickAction } from './use-quick-action';

/**
 * Step 2 — what is measured. The catalogue the company has, and ready-made
 * criteria picked by ticking them; each one brings the scale it is rated on,
 * so this step never sends anyone back to the first.
 */
export function CriteriaStep({ setup, canManage, onEdit }: StepProps) {
    const { busy, run } = useQuickAction();
    const [picked, setPicked] = useState<string[]>([]);

    const available = setup.library.criteria.filter((c) => !c.installed);
    const toggle = (key: string) =>
        setPicked((current) =>
            current.includes(key)
                ? current.filter((value) => value !== key)
                : [...current, key],
        );

    const addPicked = () =>
        run('picked', kpiConfigRoutes.library.criteria, { keys: picked }, () =>
            setPicked([]),
        );

    return (
        <div className="space-y-8">
            <Group
                title="Your criteria"
                hint="Frameworks draw from this list, so the whole company asks each question the same way."
            >
                {setup.criteria.length === 0 ? (
                    <EmptyNote>
                        No criteria yet. Tick a few ready-made ones below — they
                        come with the scale each is rated on.
                    </EmptyNote>
                ) : (
                    <ul className="divide-y divide-border overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border">
                        {setup.criteria.map((criterion) => (
                            <li
                                key={criterion.id}
                                className="flex items-center gap-3 px-3.5 py-2.5"
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <p className="text-sm font-medium">
                                            {criterion.name}
                                        </p>
                                        {criterion.scale_name && (
                                            <Pill>{criterion.scale_name}</Pill>
                                        )}
                                        {!criterion.is_active && (
                                            <Pill tone="warning">
                                                Not offered
                                            </Pill>
                                        )}
                                    </div>
                                    {criterion.description && (
                                        <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                            {criterion.description}
                                        </p>
                                    )}
                                </div>
                                <span className="hidden text-[11px] text-muted-foreground tabular-nums sm:block">
                                    in {criterion.usage_count}{' '}
                                    {criterion.usage_count === 1
                                        ? 'framework'
                                        : 'frameworks'}
                                </span>
                                {canManage && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-8 shrink-0"
                                        aria-label={`Edit ${criterion.name}`}
                                        onClick={() =>
                                            onEdit({
                                                kind: 'criterion',
                                                criterion,
                                            })
                                        }
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </Group>

            {canManage && (
                <Group
                    tone="library"
                    title="Ready-made criteria"
                    hint="Tick the ones you review on, then add them together."
                    action={
                        available.length > 0 && (
                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        setPicked(
                                            picked.length === available.length
                                                ? []
                                                : available.map((c) => c.key),
                                        )
                                    }
                                >
                                    {picked.length === available.length
                                        ? 'Clear'
                                        : 'Select all'}
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={
                                        picked.length === 0 || busy !== null
                                    }
                                    onClick={addPicked}
                                >
                                    {busy === 'picked' && <Spinner />}
                                    Add{' '}
                                    {picked.length > 0
                                        ? `${picked.length} selected`
                                        : 'selected'}
                                </Button>
                            </div>
                        )
                    }
                >
                    <div className="grid gap-2 sm:grid-cols-2">
                        {setup.library.criteria.map((criterion) => {
                            const checked = picked.includes(criterion.key);
                            const id = `library-criterion-${criterion.key}`;

                            return (
                                <label
                                    key={criterion.key}
                                    htmlFor={id}
                                    className={cn(
                                        'flex items-start gap-3 rounded-xl border p-3 transition-colors',
                                        criterion.installed
                                            ? 'cursor-default border-sidebar-border/50 bg-muted/20 opacity-75 dark:border-sidebar-border'
                                            : checked
                                              ? 'cursor-pointer border-[#0ABFBF] bg-[#0ABFBF]/[0.05] ring-1 ring-[#0ABFBF]/30'
                                              : 'cursor-pointer border-sidebar-border/70 bg-card hover:border-[#0ABFBF]/40 dark:border-sidebar-border',
                                    )}
                                >
                                    {criterion.installed ? (
                                        <span className="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-sm bg-emerald-500 text-white">
                                            <Check className="size-3" />
                                        </span>
                                    ) : (
                                        <Checkbox
                                            id={id}
                                            checked={checked}
                                            onCheckedChange={() =>
                                                toggle(criterion.key)
                                            }
                                            className="mt-0.5"
                                        />
                                    )}
                                    <span className="min-w-0 flex-1">
                                        <span className="flex flex-wrap items-center gap-1.5">
                                            <span className="text-sm font-medium">
                                                {criterion.name}
                                            </span>
                                            {criterion.installed && (
                                                <span className="text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                                                    Added
                                                </span>
                                            )}
                                        </span>
                                        <span className="mt-0.5 block text-xs leading-relaxed text-muted-foreground">
                                            {criterion.description}
                                        </span>
                                        <span className="mt-1.5 flex flex-wrap gap-1">
                                            <Pill>
                                                {criterion.scale}
                                                {criterion.scale_descriptor
                                                    ? ` · ${criterion.scale_descriptor}`
                                                    : ''}
                                            </Pill>
                                        </span>
                                    </span>
                                </label>
                            );
                        })}
                    </div>

                    {setup.scales.length > 0 ? (
                        <CreateTile
                            title="Write your own criterion"
                            description="Something only your company reviews — say what it means, and pick the scale it is rated on."
                            onClick={() =>
                                onEdit({ kind: 'criterion', criterion: null })
                            }
                        />
                    ) : (
                        <p className="text-xs text-muted-foreground">
                            To write your own criterion, add a rating scale
                            first — ready-made criteria bring theirs with them.
                        </p>
                    )}
                </Group>
            )}
        </div>
    );
}
