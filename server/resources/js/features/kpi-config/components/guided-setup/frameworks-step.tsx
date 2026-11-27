import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { RatingLadder } from '@/features/performance/components/rating-ladder';
import { cn } from '@/lib/utils';
import { audienceLabel } from '../../constants';
import { kpiConfigRoutes } from '../../routes';
import type { LibraryFramework } from '../../types';
import { CreateTile, EmptyNote, Group, ItemCard, Pill } from './parts';
import type { StepProps } from './types';
import { useQuickAction } from './use-quick-action';

/**
 * Step 3 — what an appraisal looks like. The company's frameworks with their
 * sections and rating ladder; ready-made frameworks shown down to every
 * question they ask, taken whole (criteria and scales included) under any name;
 * or one built in the full editor.
 */
export function FrameworksStep({ setup, canManage, onEdit }: StepProps) {
    return (
        <div className="space-y-8">
            <Group
                title="Your frameworks"
                hint="Each reviews a group of people against weighted sections. The default covers anyone no other framework does."
            >
                {setup.templates.length === 0 ? (
                    <EmptyNote>
                        No frameworks yet. Start from a ready-made one below —
                        you can reweight or reword anything afterwards.
                    </EmptyNote>
                ) : (
                    <div className="grid gap-3 lg:grid-cols-2">
                        {setup.templates.map((template) => (
                            <ItemCard
                                key={template.id}
                                title={template.name}
                                badges={
                                    <>
                                        {template.is_default && (
                                            <Pill tone="brand">Default</Pill>
                                        )}
                                        {!template.is_active && (
                                            <Pill tone="warning">
                                                Not offered
                                            </Pill>
                                        )}
                                        <Pill>{audienceLabel(template)}</Pill>
                                    </>
                                }
                                description={template.description}
                                meta={`${template.items_count} criteria · ${template.evaluations_count} appraisals`}
                                onEdit={
                                    canManage
                                        ? () =>
                                              onEdit({
                                                  kind: 'framework',
                                                  template,
                                              })
                                        : undefined
                                }
                            >
                                <SectionBar sections={template.sections} />
                                <div className="rounded-lg border border-border/60 bg-muted/20 p-2.5">
                                    <RatingLadder
                                        bands={template.bands}
                                        percent={null}
                                    />
                                </div>
                            </ItemCard>
                        ))}
                    </div>
                )}
            </Group>

            {canManage && (
                <Group
                    tone="library"
                    title="Ready-made frameworks"
                    hint="Each comes with its criteria and scales. Open one to see every question it asks."
                >
                    <div className="grid gap-3">
                        {setup.library.frameworks.map((framework) => (
                            <LibraryFrameworkCard
                                key={framework.key}
                                framework={framework}
                            />
                        ))}
                        <CreateTile
                            title="Build your own framework"
                            description="Sections, weights, the criteria inside them, who it covers and how a result is reported — all in one editor."
                            onClick={() =>
                                onEdit({ kind: 'framework', template: null })
                            }
                        />
                    </div>
                </Group>
            )}
        </div>
    );
}

/** The sections as one bar: each as wide as its share of the appraisal. */
export function SectionBar({
    sections,
}: {
    sections: { key: string; name: string; weight: number }[];
}) {
    const total = sections.reduce((sum, s) => sum + (s.weight || 0), 0) || 1;
    const shades = [
        'bg-[#0F2044]',
        'bg-[#0ABFBF]',
        'bg-indigo-400',
        'bg-amber-400',
        'bg-rose-400',
        'bg-slate-400',
    ];

    return (
        <div className="space-y-1.5">
            <div className="flex h-2 overflow-hidden rounded-full bg-muted">
                {sections.map((section, index) => (
                    <span
                        key={section.key}
                        className={cn('h-full', shades[index % shades.length])}
                        style={{ width: `${(section.weight / total) * 100}%` }}
                        title={`${section.name} · ${section.weight}%`}
                    />
                ))}
            </div>
            <ul className="flex flex-wrap gap-x-3 gap-y-1">
                {sections.map((section, index) => (
                    <li
                        key={section.key}
                        className="flex items-center gap-1.5 text-[11px] text-muted-foreground"
                    >
                        <span
                            className={cn(
                                'size-2 rounded-full',
                                shades[index % shades.length],
                            )}
                        />
                        {section.name}
                        <span className="font-semibold text-foreground tabular-nums">
                            {section.weight}%
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function LibraryFrameworkCard({ framework }: { framework: LibraryFramework }) {
    const { busy, run } = useQuickAction();
    const [expanded, setExpanded] = useState(false);
    const [taking, setTaking] = useState(false);
    const [name, setName] = useState('');

    const take = () =>
        run(
            'take',
            kpiConfigRoutes.library.frameworks,
            {
                blueprint: framework.key,
                // A second copy is told apart from the first by name.
                name:
                    name.trim() ||
                    (framework.installed ? `${framework.name} (copy)` : null),
            },
            () => {
                setTaking(false);
                setName('');
            },
        );

    return (
        <ItemCard
            muted
            title={framework.name}
            badges={
                <>
                    <Pill>{framework.items.length} criteria</Pill>
                    {framework.installed && (
                        <Pill tone="brand">You have this one</Pill>
                    )}
                </>
            }
            description={framework.description}
        >
            <SectionBar sections={framework.sections} />

            <button
                type="button"
                onClick={() => setExpanded((open) => !open)}
                aria-expanded={expanded}
                className="flex w-fit items-center gap-1 text-xs font-medium text-[#0a8b91] hover:underline dark:text-[#0ABFBF]"
            >
                <ChevronDown
                    className={cn(
                        'size-3.5 transition-transform',
                        expanded && 'rotate-180',
                    )}
                />
                {expanded ? 'Hide the questions' : 'See every question'}
            </button>

            {expanded && (
                <div className="grid gap-2 sm:grid-cols-2">
                    {framework.sections.map((section) => (
                        <div
                            key={section.key}
                            className="rounded-lg border border-border bg-background p-2.5"
                        >
                            <p className="flex items-baseline justify-between gap-2 text-xs font-semibold">
                                {section.name}
                                <span className="font-normal text-muted-foreground tabular-nums">
                                    {section.weight}% of the result
                                </span>
                            </p>
                            <ul className="mt-1.5 space-y-1">
                                {framework.items
                                    .filter(
                                        (item) => item.section === section.key,
                                    )
                                    .map((item) => (
                                        <li
                                            key={item.criterion}
                                            className="flex items-baseline justify-between gap-2 text-[11px]"
                                            title={item.description}
                                        >
                                            <span className="text-muted-foreground">
                                                {item.name}
                                                <span className="text-muted-foreground/60">
                                                    {' · '}
                                                    {item.scale}
                                                </span>
                                            </span>
                                            <span className="shrink-0 text-muted-foreground/70 tabular-nums">
                                                {item.weight}%
                                            </span>
                                        </li>
                                    ))}
                            </ul>
                        </div>
                    ))}
                </div>
            )}

            {taking ? (
                <form
                    className="flex flex-col gap-2 rounded-lg border border-[#0ABFBF]/30 bg-[#0ABFBF]/[0.04] p-2.5 sm:flex-row sm:items-center"
                    onSubmit={(event) => {
                        event.preventDefault();
                        take();
                    }}
                >
                    <Input
                        autoFocus
                        value={name}
                        onChange={(event) => setName(event.target.value)}
                        placeholder={
                            framework.installed
                                ? `${framework.name} (copy)`
                                : framework.name
                        }
                        aria-label="Name the framework"
                        maxLength={120}
                        className="h-8 bg-background sm:flex-1"
                    />
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => setTaking(false)}
                            disabled={busy !== null}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={busy !== null}
                        >
                            {busy === 'take' && <Spinner />}
                            Add framework
                        </Button>
                    </div>
                </form>
            ) : (
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className="text-[11px] text-muted-foreground">
                        Rated on {framework.scale} · reported as{' '}
                        {framework.result_display === 'percent'
                            ? 'a percentage'
                            : framework.result_display === 'points'
                              ? 'points out of 5'
                              : 'a rating band'}
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        variant={framework.installed ? 'outline' : 'default'}
                        className="h-8"
                        onClick={() => setTaking(true)}
                    >
                        {framework.installed
                            ? 'Add another copy'
                            : 'Use this framework'}
                    </Button>
                </div>
            )}
        </ItemCard>
    );
}
