import { FormSelect } from '@/components/form-select';
import { cn } from '@/lib/utils';
import type { BorderKey, Orientation, PaperKey } from '../../types';
import { Group, Segmented, Toggle } from './controls';
import { LayoutGlyph } from './layout-glyph';
import type { PanelProps } from './types';

/**
 * How the page is composed: the layout, its orientation, paper and frame, and
 * what else it shows — the number, the dates and the code to check it by.
 */
export function LayoutPanel({
    draft,
    catalogue,
    setDesign,
    disabled,
}: PanelProps) {
    const { design } = draft;
    const current = catalogue.layouts.find((l) => l.key === design.layout);

    return (
        <div className="flex flex-col gap-8">
            <Group
                title="Layout"
                hint="Choosing one brings the orientation and frame it’s drawn for. Both can be changed below."
            >
                <div
                    role="radiogroup"
                    aria-label="Layout"
                    className="grid grid-cols-2 gap-2.5 sm:grid-cols-3"
                >
                    {catalogue.layouts.map((layout) => {
                        const selected = layout.key === design.layout;

                        return (
                            <button
                                key={layout.key}
                                type="button"
                                role="radio"
                                aria-checked={selected}
                                disabled={disabled}
                                onClick={() =>
                                    setDesign({
                                        layout: layout.key,
                                        orientation: layout.orientation,
                                        border: layout.border,
                                    })
                                }
                                className={cn(
                                    'group flex flex-col items-stretch gap-2 rounded-lg border p-2 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-60',
                                    selected
                                        ? 'border-foreground bg-muted/60'
                                        : 'border-border hover:border-foreground/40',
                                )}
                            >
                                <span className="flex h-16 items-center justify-center overflow-hidden rounded-md bg-muted/60 p-1.5">
                                    <span className="h-full shadow-sm">
                                        <LayoutGlyph
                                            layout={layout.key}
                                            colors={design.colors}
                                        />
                                    </span>
                                </span>
                                <span className="px-0.5 text-xs font-medium">
                                    {layout.label}
                                </span>
                            </button>
                        );
                    })}
                </div>
                {current && (
                    <p className="text-xs text-muted-foreground">
                        {current.description}
                    </p>
                )}
            </Group>

            <Group title="Page">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <Segmented<Orientation>
                        label="Orientation"
                        value={design.orientation}
                        onChange={(orientation) => setDesign({ orientation })}
                        disabled={disabled}
                        options={[
                            { value: 'landscape', label: 'Landscape' },
                            { value: 'portrait', label: 'Portrait' },
                        ]}
                    />
                    <FormSelect
                        aria-label="Paper size"
                        value={design.paper}
                        onChange={(paper) =>
                            setDesign({ paper: paper as PaperKey })
                        }
                        disabled={disabled}
                        options={catalogue.papers.map((p) => ({
                            value: p.key,
                            label: p.label,
                        }))}
                    />
                </div>
                <FormSelect
                    aria-label="Frame"
                    value={design.border}
                    onChange={(border) =>
                        setDesign({ border: border as BorderKey })
                    }
                    disabled={disabled}
                    options={catalogue.borders.map((b) => ({
                        value: b.key,
                        label: b.label,
                    }))}
                />
            </Group>

            <Group
                title="On the page"
                hint="What else each certificate carries."
            >
                <Toggle
                    label="Its number"
                    checked={design.show.number}
                    onChange={(number) =>
                        setDesign({ show: { ...design.show, number } })
                    }
                    disabled={disabled}
                />
                <Toggle
                    label="Its dates"
                    hint="Issued, completed, valid until — whichever the certificate has."
                    checked={design.show.dates}
                    onChange={(dates) =>
                        setDesign({ show: { ...design.show, dates } })
                    }
                    disabled={disabled}
                />
                <Toggle
                    label="A code to check it by"
                    hint="A QR code and a short code anyone can enter on your verification page to see that it’s genuine."
                    checked={design.show.qr}
                    onChange={(qr) =>
                        setDesign({ show: { ...design.show, qr } })
                    }
                    disabled={disabled}
                />
            </Group>
        </div>
    );
}
