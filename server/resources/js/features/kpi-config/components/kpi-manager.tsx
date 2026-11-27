import { router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Check,
    ChevronRight,
    Pencil,
    PlayCircle,
    Plus,
    Sparkles,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { RatingLadder } from '@/features/performance/components/rating-ladder';
import { PeriodStatusBadge } from '@/features/performance/components/status-badge';
import { formatDate } from '@/features/performance/constants';
import type {
    EvaluationPeriodOption,
    ReviewTemplateOption,
} from '@/features/performance/types';
import { cn } from '@/lib/utils';
import { audienceLabel } from '../constants';
import { kpiConfigRoutes } from '../routes';
import { SETUP_STEPS, setupProgress } from '../setup-steps';
import type { SetupStepKey } from '../setup-steps';
import type {
    KpiCriterion,
    KpiSetupPageProps,
    RatingScaleOption,
} from '../types';
import { CriterionModal } from './criterion-modal';
import { FrameworkModal } from './framework-modal';
import { SectionBar } from './guided-setup/frameworks-step';
import { ScalePreview } from './guided-setup/scale-preview';
import { PeriodModal } from './period-modal';
import { RatingScaleModal } from './rating-scale-modal';

type ConfirmConfig = {
    title: string;
    description: ReactNode;
    confirmLabel: string;
    run: () => void;
};

/** The four parts of the framework, in the order each builds on the last. */
export type KpiTab = SetupStepKey;

type Props = KpiSetupPageProps & {
    /** The tab it opens on; the first unfinished part when not given. */
    initialTab?: KpiTab;
    /**
     * Opens the guided setup (ADR 0110) at a step — offered as "Add
     * ready-made" on each part. Left out where the screen is itself inside a
     * guide (the company setup wizard).
     */
    onGuide?: (step: KpiTab) => void;
};

/**
 * The performance framework (ADR 0028) with every action Company Setup offers
 * on it — frameworks, rating scales, the criteria catalogue and review cycles,
 * each created, edited, archived, restored and deleted in its own tab. Rendered
 * by the Performance framework screen and by the setup wizard's step for it,
 * from the same props.
 */
export function KpiManager({
    templates,
    archivedTemplates,
    scales,
    archivedScales,
    criteria,
    archivedCriteria,
    periods,
    archivedPeriods,
    audiences,
    tones,
    defaultBands,
    can,
    initialTab,
    onGuide,
}: Props) {
    const progress = setupProgress({ scales, criteria, templates, periods });
    const [tab, setTab] = useState<KpiTab>(
        () =>
            initialTab ??
            SETUP_STEPS.find((step) => !progress[step.key].done)?.key ??
            'frameworks',
    );
    const library = onGuide && can.manage ? () => onGuide(tab) : undefined;

    const [frameworkForm, setFrameworkForm] = useState<{
        open: boolean;
        template: ReviewTemplateOption | null;
    }>({ open: false, template: null });
    const [scaleForm, setScaleForm] = useState<{
        open: boolean;
        scale: RatingScaleOption | null;
    }>({ open: false, scale: null });
    const [criterionForm, setCriterionForm] = useState<{
        open: boolean;
        criterion: KpiCriterion | null;
    }>({ open: false, criterion: null });
    const [periodForm, setPeriodForm] = useState<{
        open: boolean;
        period: EvaluationPeriodOption | null;
    }>({ open: false, period: null });

    const [confirm, setConfirm] = useState<ConfirmConfig | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    const withProcessing = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => {
            setProcessing(false);
            setConfirmOpen(false);
        },
    };

    const askConfirm = (config: ConfirmConfig) => {
        setConfirm(config);
        setConfirmOpen(true);
    };

    const archiveAction = (
        label: string,
        note: string,
        run: () => void,
    ): ConfirmConfig => ({
        title: `Archive “${label}”?`,
        description: note,
        confirmLabel: 'Archive',
        run,
    });

    const deleteAction = (
        label: string,
        note: string,
        run: () => void,
    ): ConfirmConfig => ({
        title: `Permanently delete “${label}”?`,
        description: note,
        confirmLabel: 'Delete permanently',
        run,
    });

    return (
        <>
            {/* The four parts, in the order each builds on the last. Each is a
                tab, and says whether an appraisal could use it yet. */}
            <div
                className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4"
                role="tablist"
                aria-label="Performance configuration"
            >
                {SETUP_STEPS.map((step, index) => {
                    const status = progress[step.key];
                    const active = tab === step.key;
                    const Icon = step.icon;

                    return (
                        <button
                            key={step.key}
                            type="button"
                            role="tab"
                            aria-selected={active}
                            onClick={() => setTab(step.key)}
                            className={cn(
                                'group relative flex items-start gap-3 rounded-xl border p-3.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                active
                                    ? 'border-[#0F2044] bg-[#0F2044] text-white shadow-sm dark:border-[#0ABFBF]/60'
                                    : 'border-sidebar-border/70 bg-card hover:border-[#0ABFBF]/50 dark:border-sidebar-border',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex size-9 shrink-0 items-center justify-center rounded-lg',
                                    active
                                        ? 'bg-white/15 text-white'
                                        : 'bg-[#0ABFBF]/10 text-[#0a8b91] dark:text-[#3fd6d6]',
                                )}
                            >
                                <Icon className="size-4.5" />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="flex items-center gap-1.5">
                                    <span
                                        className={cn(
                                            'text-[11px] font-semibold tabular-nums',
                                            active
                                                ? 'text-white/60'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {index + 1}
                                    </span>
                                    <span className="text-sm font-semibold">
                                        {step.label}
                                    </span>
                                </span>
                                <span
                                    className={cn(
                                        'mt-0.5 flex items-center gap-1 text-xs',
                                        active
                                            ? 'text-white/75'
                                            : status.done
                                              ? 'text-muted-foreground'
                                              : 'text-amber-600 dark:text-amber-400',
                                    )}
                                >
                                    {status.done && (
                                        <Check
                                            className={cn(
                                                'size-3.5',
                                                active
                                                    ? 'text-[#3fd6d6]'
                                                    : 'text-emerald-500',
                                            )}
                                        />
                                    )}
                                    {status.summary}
                                </span>
                                <span
                                    className={cn(
                                        'mt-1 line-clamp-2 text-[11px] leading-snug',
                                        active
                                            ? 'text-white/60'
                                            : 'text-muted-foreground/80',
                                    )}
                                >
                                    {step.question}
                                </span>
                            </span>
                            {index < SETUP_STEPS.length - 1 && (
                                <ChevronRight
                                    className="absolute top-1/2 -right-2 z-10 hidden size-4 -translate-y-1/2 rounded-full bg-background text-muted-foreground ring-1 ring-border xl:block"
                                    aria-hidden="true"
                                />
                            )}
                        </button>
                    );
                })}
            </div>

            {tab === 'scales' && (
                <ConfigSection
                    title="Rating scales"
                    subtitle="The instruments criteria are measured with. Defined once, reused everywhere."
                    canManage={can.manage}
                    newLabel="New scale"
                    onNew={() => setScaleForm({ open: true, scale: null })}
                    onLibrary={library}
                    empty={scales.length === 0}
                    emptyLabel="No rating scales yet."
                    archived={archivedScales}
                    onRestore={(scale) =>
                        router.patch(
                            kpiConfigRoutes.scales.restore(scale.hashid),
                            {},
                            { preserveScroll: true },
                        )
                    }
                    onForceDelete={(scale) =>
                        askConfirm(
                            deleteAction(
                                scale.name,
                                'This cannot be undone. A scale still in use cannot be permanently deleted.',
                                () =>
                                    router.delete(
                                        kpiConfigRoutes.scales.forceDelete(
                                            scale.hashid,
                                        ),
                                        withProcessing,
                                    ),
                            ),
                        )
                    }
                >
                    {scales.map((scale) => (
                        <div
                            key={scale.id}
                            className="flex items-center gap-3 px-4 py-3"
                        >
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#0ABFBF]/10 text-[11px] font-semibold text-[#0a7d82] tabular-nums dark:text-[#3fd6d6]">
                                {scale.descriptor.replace(' levels', 'L')}
                            </span>
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="truncate text-sm font-medium">
                                        {scale.name}
                                    </p>
                                    {scale.is_default && <Pill>Default</Pill>}
                                </div>
                                {scale.description && (
                                    <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                        {scale.description}
                                    </p>
                                )}
                                <ScalePreview {...scale} className="mt-2" />
                            </div>
                            <span className="hidden text-xs text-muted-foreground tabular-nums sm:block">
                                used {scale.usage_count}×
                            </span>
                            {can.manage && (
                                <RowActions
                                    onEdit={() =>
                                        setScaleForm({ open: true, scale })
                                    }
                                    onArchive={() =>
                                        askConfirm(
                                            archiveAction(
                                                scale.name,
                                                'It stops being offered. Appraisals already measured on it keep their own copy.',
                                                () =>
                                                    router.delete(
                                                        kpiConfigRoutes.scales.destroy(
                                                            scale.hashid,
                                                        ),
                                                        withProcessing,
                                                    ),
                                            ),
                                        )
                                    }
                                />
                            )}
                        </div>
                    ))}
                </ConfigSection>
            )}

            {tab === 'criteria' && (
                <ConfigSection
                    title="Criteria catalogue"
                    subtitle="The dimensions performance is measured on. Frameworks draw from this list."
                    canManage={can.manage}
                    newLabel="New criterion"
                    onNew={() =>
                        setCriterionForm({ open: true, criterion: null })
                    }
                    onLibrary={library}
                    empty={criteria.length === 0}
                    emptyLabel="No criteria yet."
                    archived={archivedCriteria}
                    onRestore={(criterion) =>
                        router.patch(
                            kpiConfigRoutes.criteria.restore(criterion.hashid),
                            {},
                            { preserveScroll: true },
                        )
                    }
                    onForceDelete={(criterion) =>
                        askConfirm(
                            deleteAction(
                                criterion.name,
                                'This cannot be undone. A criterion used by a framework cannot be permanently deleted.',
                                () =>
                                    router.delete(
                                        kpiConfigRoutes.criteria.forceDelete(
                                            criterion.hashid,
                                        ),
                                        withProcessing,
                                    ),
                            ),
                        )
                    }
                >
                    {criteria.map((criterion) => (
                        <div
                            key={criterion.id}
                            className="flex items-center gap-3 px-4 py-3"
                        >
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#0ABFBF]/10 text-sm font-semibold text-[#0a7d82] tabular-nums dark:text-[#3fd6d6]">
                                {criterion.weight}
                            </span>
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="truncate text-sm font-medium">
                                        {criterion.name}
                                    </p>
                                    {criterion.scale_name && (
                                        <Pill>{criterion.scale_name}</Pill>
                                    )}
                                    {!criterion.is_active && (
                                        <Pill>Inactive</Pill>
                                    )}
                                </div>
                                {criterion.description && (
                                    <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                        {criterion.description}
                                    </p>
                                )}
                            </div>
                            <span className="hidden text-xs text-muted-foreground tabular-nums sm:block">
                                in {criterion.usage_count}{' '}
                                {criterion.usage_count === 1
                                    ? 'framework'
                                    : 'frameworks'}
                            </span>
                            {can.manage && (
                                <RowActions
                                    onEdit={() =>
                                        setCriterionForm({
                                            open: true,
                                            criterion,
                                        })
                                    }
                                    onArchive={() =>
                                        askConfirm(
                                            archiveAction(
                                                criterion.name,
                                                'It stops being offered when building a framework. Frameworks already using it are untouched.',
                                                () =>
                                                    router.delete(
                                                        kpiConfigRoutes.criteria.destroy(
                                                            criterion.hashid,
                                                        ),
                                                        withProcessing,
                                                    ),
                                            ),
                                        )
                                    }
                                />
                            )}
                        </div>
                    ))}
                </ConfigSection>
            )}

            {tab === 'frameworks' && (
                <ConfigSection
                    title="Appraisal frameworks"
                    subtitle="Each one reviews a population against its own criteria, on its own rating model."
                    canManage={can.manage}
                    newLabel="New framework"
                    onNew={() =>
                        setFrameworkForm({ open: true, template: null })
                    }
                    onLibrary={library}
                    empty={templates.length === 0}
                    emptyLabel="No frameworks yet. Create one to start appraising."
                    archived={archivedTemplates}
                    onRestore={(template) =>
                        router.patch(
                            kpiConfigRoutes.frameworks.restore(template.hashid),
                            {},
                            { preserveScroll: true },
                        )
                    }
                    onForceDelete={(template) =>
                        askConfirm(
                            deleteAction(
                                template.name,
                                'This cannot be undone. A framework already used for appraisals cannot be permanently deleted.',
                                () =>
                                    router.delete(
                                        kpiConfigRoutes.frameworks.forceDelete(
                                            template.hashid,
                                        ),
                                        withProcessing,
                                    ),
                            ),
                        )
                    }
                >
                    {templates.map((template) => (
                        <div key={template.id} className="p-4">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="truncate text-sm font-semibold">
                                            {template.name}
                                        </p>
                                        {template.is_default && (
                                            <Pill>Default</Pill>
                                        )}
                                        {!template.is_active && (
                                            <Pill>Not offered</Pill>
                                        )}
                                        <Pill>{audienceLabel(template)}</Pill>
                                    </div>
                                    {template.description && (
                                        <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
                                            {template.description}
                                        </p>
                                    )}
                                </div>
                                {can.manage && (
                                    <RowActions
                                        onEdit={() =>
                                            setFrameworkForm({
                                                open: true,
                                                template,
                                            })
                                        }
                                        onArchive={() =>
                                            askConfirm(
                                                archiveAction(
                                                    template.name,
                                                    'It stops being offered for new appraisals. Appraisals already conducted under it keep their own copy.',
                                                    () =>
                                                        router.delete(
                                                            kpiConfigRoutes.frameworks.destroy(
                                                                template.hashid,
                                                            ),
                                                            withProcessing,
                                                        ),
                                                ),
                                            )
                                        }
                                    />
                                )}
                            </div>

                            <div className="mt-3">
                                <SectionBar sections={template.sections} />
                            </div>

                            <div className="mt-3 rounded-lg border border-border/60 bg-muted/20 p-3">
                                <RatingLadder
                                    bands={template.bands}
                                    percent={null}
                                />
                            </div>

                            <p className="mt-2.5 text-xs text-muted-foreground tabular-nums">
                                {template.items_count} criteria ·{' '}
                                {template.evaluations_count} appraisals
                                {template.section_weight_total !== 100 && (
                                    <span className="text-amber-600 dark:text-amber-400">
                                        {' · sections total '}
                                        {template.section_weight_total}%
                                    </span>
                                )}
                            </p>
                        </div>
                    ))}
                </ConfigSection>
            )}

            {tab === 'cycles' && (
                <ConfigSection
                    title="Review cycles"
                    subtitle="The windows appraisals are conducted in."
                    canManage={can.manage}
                    newLabel="New cycle"
                    onNew={() => setPeriodForm({ open: true, period: null })}
                    onLibrary={library}
                    empty={periods.length === 0}
                    emptyLabel="No review cycles yet."
                    archived={archivedPeriods}
                    onRestore={(period) =>
                        router.patch(
                            kpiConfigRoutes.periods.restore(period.hashid),
                            {},
                            { preserveScroll: true },
                        )
                    }
                    onForceDelete={(period) =>
                        askConfirm(
                            deleteAction(
                                period.name,
                                'This cannot be undone. A cycle with appraisals cannot be permanently deleted.',
                                () =>
                                    router.delete(
                                        kpiConfigRoutes.periods.forceDelete(
                                            period.hashid,
                                        ),
                                        withProcessing,
                                    ),
                            ),
                        )
                    }
                >
                    {periods.map((period) => (
                        <div
                            key={period.id}
                            className="flex items-center gap-3 px-4 py-3"
                        >
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="truncate text-sm font-medium">
                                        {period.name}
                                    </p>
                                    <PeriodStatusBadge status={period.status} />
                                </div>
                                <p className="mt-0.5 truncate text-xs text-muted-foreground tabular-nums">
                                    {formatDate(period.start_date)} –{' '}
                                    {formatDate(period.end_date)}
                                </p>
                            </div>
                            <span className="hidden text-xs text-muted-foreground tabular-nums sm:block">
                                {period.evaluations_count}{' '}
                                {period.evaluations_count === 1
                                    ? 'appraisal'
                                    : 'appraisals'}
                            </span>
                            {can.manage && period.status === 'draft' && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="h-8"
                                    onClick={() =>
                                        router.post(
                                            kpiConfigRoutes.periods.update(
                                                period.hashid,
                                            ),
                                            {
                                                name: period.name,
                                                start_date: period.start_date,
                                                end_date: period.end_date,
                                                status: 'open',
                                            },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <PlayCircle className="size-4" />
                                    Open it
                                </Button>
                            )}
                            {can.manage && (
                                <RowActions
                                    onEdit={() =>
                                        setPeriodForm({
                                            open: true,
                                            period,
                                        })
                                    }
                                    onArchive={() =>
                                        askConfirm(
                                            archiveAction(
                                                period.name,
                                                'It is hidden from the pickers; existing appraisals are kept. You can restore it later.',
                                                () =>
                                                    router.delete(
                                                        kpiConfigRoutes.periods.destroy(
                                                            period.hashid,
                                                        ),
                                                        withProcessing,
                                                    ),
                                            ),
                                        )
                                    }
                                />
                            )}
                        </div>
                    ))}
                </ConfigSection>
            )}

            <FrameworkModal
                template={frameworkForm.template}
                scales={scales}
                criteria={criteria}
                audiences={audiences}
                tones={tones}
                defaultBands={defaultBands}
                open={frameworkForm.open}
                onOpenChange={(open) =>
                    setFrameworkForm((prev) => ({ ...prev, open }))
                }
            />
            <RatingScaleModal
                scale={scaleForm.scale}
                open={scaleForm.open}
                onOpenChange={(open) =>
                    setScaleForm((prev) => ({ ...prev, open }))
                }
            />
            <CriterionModal
                criterion={criterionForm.criterion}
                scales={scales}
                open={criterionForm.open}
                onOpenChange={(open) =>
                    setCriterionForm((prev) => ({ ...prev, open }))
                }
            />
            <PeriodModal
                period={periodForm.period}
                open={periodForm.open}
                onOpenChange={(open) =>
                    setPeriodForm((prev) => ({ ...prev, open }))
                }
            />

            {confirm && (
                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title={confirm.title}
                    description={confirm.description}
                    confirmLabel={confirm.confirmLabel}
                    destructive
                    processing={processing}
                    onConfirm={confirm.run}
                />
            )}
        </>
    );
}

function Pill({ children }: { children: ReactNode }) {
    return (
        <span className="rounded-full border border-border bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground">
            {children}
        </span>
    );
}

type ArchivedItem = { id: number; hashid: string; name: string };

function ConfigSection<T extends ArchivedItem>({
    title,
    subtitle,
    canManage,
    newLabel,
    onNew,
    onLibrary,
    empty,
    emptyLabel,
    archived,
    onRestore,
    onForceDelete,
    children,
}: {
    title: string;
    subtitle: string;
    canManage: boolean;
    newLabel: string;
    onNew: () => void;
    /** Opens the guided setup's ready-made choices for this part. */
    onLibrary?: () => void;
    empty: boolean;
    emptyLabel: string;
    archived: T[];
    onRestore: (item: T) => void;
    onForceDelete: (item: T) => void;
    children: ReactNode;
}) {
    const [showArchived, setShowArchived] = useState(false);

    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="text-sm font-semibold">{title}</h2>
                    <p className="text-xs text-muted-foreground">{subtitle}</p>
                </div>
                <div className="flex items-center gap-2">
                    {archived.length > 0 && (
                        <Button
                            variant={showArchived ? 'secondary' : 'ghost'}
                            size="sm"
                            onClick={() => setShowArchived((value) => !value)}
                            className={cn(
                                !showArchived && 'text-muted-foreground',
                            )}
                        >
                            <Archive className="size-4" />
                            Archived
                            <span className="ml-0.5 tabular-nums">
                                ({archived.length})
                            </span>
                        </Button>
                    )}
                    {onLibrary && (
                        <Button variant="outline" size="sm" onClick={onLibrary}>
                            <Sparkles className="size-4" />
                            Add ready-made
                        </Button>
                    )}
                    {canManage && (
                        <Button size="sm" onClick={onNew}>
                            <Plus className="size-4" />
                            {newLabel}
                        </Button>
                    )}
                </div>
            </div>

            {empty ? (
                <p className="rounded-xl border border-dashed border-sidebar-border/70 bg-card/50 px-4 py-10 text-center text-sm text-muted-foreground dark:border-sidebar-border">
                    {emptyLabel}
                </p>
            ) : (
                <div className="divide-y divide-border overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border">
                    {children}
                </div>
            )}

            {showArchived && archived.length > 0 && (
                <div className="space-y-2">
                    {archived.map((item) => (
                        <div
                            key={item.id}
                            className="flex items-center gap-3 rounded-lg border border-dashed border-sidebar-border/70 bg-card/50 px-3 py-2.5 dark:border-sidebar-border"
                        >
                            <span className="min-w-0 flex-1 truncate text-sm font-medium text-muted-foreground">
                                {item.name}
                            </span>
                            {canManage && (
                                <>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => onRestore(item)}
                                    >
                                        <ArchiveRestore className="size-4" />
                                        Restore
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-8 text-muted-foreground hover:text-destructive"
                                        onClick={() => onForceDelete(item)}
                                        aria-label={`Permanently delete ${item.name}`}
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </>
                            )}
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}

function RowActions({
    onEdit,
    onArchive,
}: {
    onEdit: () => void;
    onArchive: () => void;
}) {
    return (
        <div className="flex shrink-0 items-center gap-1">
            <Button
                variant="ghost"
                size="icon"
                className="size-8"
                onClick={onEdit}
                aria-label="Edit"
            >
                <Pencil className="size-4" />
            </Button>
            <Button
                variant="ghost"
                size="icon"
                className="size-8 text-muted-foreground hover:text-destructive"
                onClick={onArchive}
                aria-label="Archive"
            >
                <Archive className="size-4" />
            </Button>
        </div>
    );
}
