import { Button } from '@/components/ui/button';
import { kpiConfigRoutes } from '../../routes';
import {
    AddButton,
    CreateTile,
    EmptyNote,
    Group,
    ItemCard,
    Pill,
} from './parts';
import { ScalePreview } from './scale-preview';
import type { StepProps } from './types';
import { useQuickAction } from './use-quick-action';

/**
 * Step 1 — how people are rated. What the company has, drawn as the evaluator
 * will see it; the ready-made scales, one click each; or one designed here.
 */
export function ScalesStep({ setup, canManage, onEdit }: StepProps) {
    const { busy, run } = useQuickAction();
    const missing = setup.library.scales.filter((scale) => !scale.installed);

    return (
        <div className="space-y-8">
            <Group
                title="Your rating scales"
                hint="The default is the one new criteria start on."
            >
                {setup.scales.length === 0 ? (
                    <EmptyNote>
                        No scales yet. Most companies start with the 5-point
                        rating — add it below in one click.
                    </EmptyNote>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {setup.scales.map((scale) => (
                            <ItemCard
                                key={scale.id}
                                title={scale.name}
                                badges={
                                    scale.is_default && (
                                        <Pill tone="brand">Default</Pill>
                                    )
                                }
                                description={scale.description}
                                meta={`${scale.descriptor} · used ${scale.usage_count}×`}
                                onEdit={
                                    canManage
                                        ? () => onEdit({ kind: 'scale', scale })
                                        : undefined
                                }
                            >
                                <ScalePreview {...scale} />
                            </ItemCard>
                        ))}
                    </div>
                )}
            </Group>

            {canManage && (
                <Group
                    tone="library"
                    title="Ready-made scales"
                    hint="Proven instruments. Add one as it is, and adjust it any time."
                    action={
                        missing.length > 1 && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={busy !== null}
                                onClick={() =>
                                    run('all', kpiConfigRoutes.library.scales, {
                                        names: missing.map((s) => s.name),
                                    })
                                }
                            >
                                Add all {missing.length}
                            </Button>
                        )
                    }
                >
                    <div className="grid gap-3 sm:grid-cols-2">
                        {setup.library.scales.map((scale) => (
                            <ItemCard
                                key={scale.name}
                                muted
                                title={scale.name}
                                description={scale.description}
                                meta={scale.descriptor}
                                action={
                                    <AddButton
                                        added={scale.installed}
                                        busy={
                                            busy === scale.name ||
                                            busy === 'all'
                                        }
                                        disabled={busy !== null}
                                        onClick={() =>
                                            run(
                                                scale.name,
                                                kpiConfigRoutes.library.scales,
                                                { names: [scale.name] },
                                            )
                                        }
                                    />
                                }
                            >
                                <ScalePreview {...scale} />
                            </ItemCard>
                        ))}
                        <CreateTile
                            title="Design your own scale"
                            description="A range of points, a percentage, or levels named in your own words."
                            onClick={() =>
                                onEdit({ kind: 'scale', scale: null })
                            }
                        />
                    </div>
                </Group>
            )}
        </div>
    );
}
