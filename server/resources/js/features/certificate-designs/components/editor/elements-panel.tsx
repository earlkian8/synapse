import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    AlignVerticalJustifyCenter,
    AlignVerticalJustifyEnd,
    AlignVerticalJustifyStart,
    Bold,
    RotateCcw,
} from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import { artworkGaps } from '../../constants';
import type {
    ArtworkBox,
    ArtworkElement,
    ArtworkElementKey,
    ArtworkElementType,
    HorizontalAlign,
    VerticalAlign,
} from '../../types';
import { ColorInput, Group } from './controls';
import { FontSelect } from './look-panel';
import type { PanelProps } from './types';

const ALIGNS: {
    value: HorizontalAlign;
    label: string;
    icon: typeof AlignLeft;
}[] = [
    { value: 'left', label: 'Left', icon: AlignLeft },
    { value: 'center', label: 'Centre', icon: AlignCenter },
    { value: 'right', label: 'Right', icon: AlignRight },
];

const VALIGNS: {
    value: VerticalAlign;
    label: string;
    icon: typeof AlignLeft;
}[] = [
    { value: 'top', label: 'Top', icon: AlignVerticalJustifyStart },
    { value: 'middle', label: 'Middle', icon: AlignVerticalJustifyCenter },
    { value: 'bottom', label: 'Foot', icon: AlignVerticalJustifyEnd },
];

const POSITION: { key: keyof ArtworkBox; label: string }[] = [
    { key: 'x', label: 'From left' },
    { key: 'y', label: 'From top' },
    { key: 'w', label: 'Width' },
    { key: 'h', label: 'Height' },
];

/**
 * The elements set on the company's own artwork: each can be shown or not,
 * and the one picked — here or on the page — opens to its face, size, colour,
 * alignment and exact place. The page is where they are dragged into place;
 * this is where they are finished.
 */
export function ElementsPanel({
    draft,
    catalogue,
    setDesign,
    errors,
    disabled,
    selected,
    setSelected,
}: PanelProps) {
    const { design, content } = draft;
    const { elements } = design.artwork;
    const [resetting, setResetting] = useState(false);
    const min = catalogue.artwork.min_box;

    const update = (key: ArtworkElementKey, change: Partial<ArtworkElement>) =>
        setDesign({
            artwork: {
                ...design.artwork,
                elements: {
                    ...elements,
                    [key]: { ...elements[key], ...change },
                },
            },
        });

    const toggle = (key: ArtworkElementKey, show: boolean) => {
        const artwork = {
            ...design.artwork,
            elements: { ...elements, [key]: { ...elements[key], show } },
        };

        // The QR code's switch is the one under Layout, too: one answer to "is there a code?".
        setDesign(
            key === 'qr'
                ? { artwork, show: { ...design.show, qr: show } }
                : { artwork },
        );

        if (show) {
            setSelected(key);
        }
    };

    const gaps = artworkGaps(design, content);

    return (
        <div className="flex flex-col gap-6">
            <Group
                title="Elements"
                hint="Drag each box on the page into place, or choose one here. Text is set at its size or smaller, so a long name always fits its box."
            >
                <ul className="flex flex-col divide-y divide-border rounded-lg border border-border">
                    {catalogue.artwork.elements.map((meta) => {
                        const element = elements[meta.key];
                        const shown =
                            element.show &&
                            (meta.key !== 'qr' || design.show.qr);
                        const open = shown && selected === meta.key;
                        const empty = shown ? (gaps[meta.key] ?? null) : null;
                        const flagged = Object.keys(errors).some((k) =>
                            k.startsWith(
                                `design.artwork.elements.${meta.key}.`,
                            ),
                        );

                        return (
                            <li key={meta.key} className="flex flex-col">
                                <div
                                    className={cn(
                                        'flex items-center gap-3 px-3 py-2.5 transition-colors',
                                        open && 'bg-muted/60',
                                    )}
                                >
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setSelected(open ? null : meta.key)
                                        }
                                        disabled={!shown}
                                        aria-expanded={open}
                                        className="flex min-w-0 flex-1 flex-col items-start gap-0.5 rounded-sm text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default"
                                    >
                                        <span
                                            className={cn(
                                                'flex items-center gap-1.5 text-sm',
                                                !shown &&
                                                    'text-muted-foreground',
                                            )}
                                        >
                                            {meta.label}
                                            {flagged && (
                                                <span
                                                    className="size-1.5 rounded-full bg-destructive"
                                                    aria-label="has a problem"
                                                />
                                            )}
                                        </span>
                                        <span className="truncate text-xs text-muted-foreground">
                                            {!shown
                                                ? 'Not on the page'
                                                : (empty ??
                                                  summary(
                                                      meta.type,
                                                      element,
                                                      catalogue.fonts,
                                                  ))}
                                        </span>
                                    </button>
                                    <Switch
                                        checked={shown}
                                        onCheckedChange={(show) =>
                                            toggle(meta.key, show)
                                        }
                                        disabled={disabled}
                                        aria-label={`Show ${meta.label.toLowerCase()}`}
                                    />
                                </div>

                                {open && (
                                    <ElementSettings
                                        elementKey={meta.key}
                                        type={meta.type}
                                        element={element}
                                        fonts={catalogue.fonts}
                                        size={catalogue.artwork.size}
                                        min={min}
                                        errors={errors}
                                        onChange={(change) =>
                                            update(meta.key, change)
                                        }
                                        disabled={disabled}
                                    />
                                )}
                            </li>
                        );
                    })}
                </ul>
            </Group>

            <div>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="-ml-2 text-muted-foreground"
                    onClick={() => setResetting(true)}
                    disabled={disabled}
                >
                    <RotateCcw className="size-4" />
                    Put every box back where it started
                </Button>
            </div>

            <ConfirmDialog
                open={resetting}
                onOpenChange={setResetting}
                title="Put every box back where it started?"
                description="Each element returns to its starting place for this shape of page. Faces, sizes and colours stay as they are."
                confirmLabel="Put them back"
                cancelLabel="Keep them where they are"
                onConfirm={() => {
                    const places = catalogue.artwork.places[design.orientation];
                    const next = Object.fromEntries(
                        Object.entries(elements).map(([key, element]) => {
                            const place = places[key as ArtworkElementKey];

                            return [
                                key,
                                {
                                    ...element,
                                    x: place.x,
                                    y: place.y,
                                    w: place.w,
                                    h: place.h,
                                },
                            ];
                        }),
                    ) as typeof elements;

                    setDesign({
                        artwork: { ...design.artwork, elements: next },
                    });
                    setResetting(false);
                }}
            />
        </div>
    );
}

/** One line on how an element is set: "Cinzel, 30 pt, bold". */
function summary(
    type: ArtworkElementType,
    element: ArtworkElement,
    fonts: PanelProps['catalogue']['fonts'],
): string {
    if (type === 'logo') {
        return 'Your company’s logo';
    }

    if (type === 'qr') {
        return 'With its code underneath, where there’s room';
    }

    const face =
        fonts.find((f) => f.key === element.font)?.label ?? element.font;

    return [
        face,
        `${element.size} pt`,
        element.bold && type === 'text' ? 'bold' : null,
    ]
        .filter(Boolean)
        .join(', ');
}

function ElementSettings({
    elementKey,
    type,
    element,
    fonts,
    size,
    min,
    errors,
    onChange,
    disabled,
}: {
    elementKey: ArtworkElementKey;
    type: ArtworkElementType;
    element: ArtworkElement;
    fonts: PanelProps['catalogue']['fonts'];
    size: { min: number; max: number };
    min: number;
    errors: Record<string, string>;
    onChange: (change: Partial<ArtworkElement>) => void;
    disabled: boolean;
}) {
    const error = (field: string) =>
        errors[`design.artwork.elements.${elementKey}.${field}`];
    const typed = type === 'text' || type === 'signatures';

    return (
        <div className="flex flex-col gap-4 border-t border-border bg-muted/30 px-3 pt-3 pb-4">
            {typed && (
                <div className="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2">
                    <FontSelect
                        label="Face"
                        value={element.font}
                        fonts={fonts.filter(
                            (f) => elementKey !== 'body' || f.body,
                        )}
                        onChange={(font) => onChange({ font })}
                        disabled={disabled}
                    />
                    <div className="flex items-end gap-1.5">
                        <NumberField
                            label="Size"
                            suffix="pt"
                            value={element.size}
                            min={size.min}
                            max={size.max}
                            step={0.5}
                            onChange={(value) => onChange({ size: value })}
                            disabled={disabled}
                            className="w-24"
                        />
                        {type === 'text' && (
                            <Button
                                type="button"
                                variant={element.bold ? 'secondary' : 'outline'}
                                size="icon"
                                className="size-9"
                                aria-label="Bold"
                                aria-pressed={element.bold}
                                onClick={() =>
                                    onChange({ bold: !element.bold })
                                }
                                disabled={disabled}
                            >
                                <Bold className="size-4" />
                            </Button>
                        )}
                    </div>
                </div>
            )}
            {(error('font') || error('size')) && (
                <p className="-mt-2 text-xs text-destructive">
                    {error('font') ?? error('size')}
                </p>
            )}

            {type === 'qr' && (
                <NumberField
                    label="Code underneath"
                    suffix="pt"
                    value={element.size}
                    min={size.min}
                    max={12}
                    step={0.5}
                    onChange={(value) => onChange({ size: value })}
                    disabled={disabled}
                    className="w-28"
                />
            )}

            {type !== 'logo' && (
                <ColorInput
                    label={type === 'qr' ? 'Ink' : 'Colour'}
                    value={element.color}
                    onChange={(color) => onChange({ color })}
                    error={error('color')}
                    disabled={disabled}
                />
            )}

            <div className="grid grid-cols-2 gap-2">
                <IconChoice
                    label="Across"
                    options={ALIGNS}
                    value={element.align}
                    onChange={(align) => onChange({ align })}
                    disabled={disabled}
                />
                <IconChoice
                    label="Down"
                    options={VALIGNS}
                    value={element.valign}
                    onChange={(valign) => onChange({ valign })}
                    disabled={disabled}
                />
            </div>

            <fieldset className="flex flex-col gap-1.5">
                <legend className="mb-1.5 text-xs text-muted-foreground">
                    Place exactly, in percent of the page
                </legend>
                <div className="grid grid-cols-4 gap-2">
                    {POSITION.map((field) => (
                        <NumberField
                            key={field.key}
                            label={field.label}
                            suffix="%"
                            value={element[field.key]}
                            min={
                                field.key === 'w' || field.key === 'h' ? min : 0
                            }
                            max={100}
                            step={0.5}
                            compact
                            onChange={(value) =>
                                onChange(place(element, field.key, value, min))
                            }
                            disabled={disabled}
                        />
                    ))}
                </div>
            </fieldset>
        </div>
    );
}

/** A box with one side changed, kept on the page and no smaller than allowed. */
function place(
    box: ArtworkBox,
    key: keyof ArtworkBox,
    value: number,
    min: number,
): ArtworkBox {
    const round = (n: number) => Math.round(n * 100) / 100;

    switch (key) {
        case 'x': {
            const x = Math.max(0, Math.min(100 - box.w, value));

            return { ...box, x: round(x) };
        }
        case 'y': {
            const y = Math.max(0, Math.min(100 - box.h, value));

            return { ...box, y: round(y) };
        }
        case 'w':
            return {
                ...box,
                w: round(Math.max(min, Math.min(100 - box.x, value))),
            };
        case 'h':
            return {
                ...box,
                h: round(Math.max(min, Math.min(100 - box.y, value))),
            };
    }
}

/** A choice of a few, each an icon, labelled for assistive technology. */
function IconChoice<T extends string>({
    label,
    options,
    value,
    onChange,
    disabled,
}: {
    label: string;
    options: { value: T; label: string; icon: typeof AlignLeft }[];
    value: T;
    onChange: (value: T) => void;
    disabled?: boolean;
}) {
    return (
        <div className="flex flex-col gap-1.5">
            <span className="text-xs text-muted-foreground">{label}</span>
            <div
                role="radiogroup"
                aria-label={label}
                className="inline-flex rounded-lg bg-muted p-0.5"
            >
                {options.map((option) => {
                    const Icon = option.icon;
                    const selected = option.value === value;

                    return (
                        <button
                            key={option.value}
                            type="button"
                            role="radio"
                            aria-checked={selected}
                            aria-label={option.label}
                            title={option.label}
                            disabled={disabled}
                            onClick={() => onChange(option.value)}
                            className={cn(
                                'flex flex-1 items-center justify-center rounded-md py-1.5 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50',
                                selected
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Icon className="size-4" />
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

/**
 * A number, typed or stepped with the arrow keys. What is typed is kept while
 * it isn't a number in range yet, and given back as the value on leaving.
 */
function NumberField({
    label,
    suffix,
    value,
    min,
    max,
    step,
    onChange,
    disabled,
    compact = false,
    className,
}: {
    label: ReactNode;
    suffix: string;
    value: number;
    min: number;
    max: number;
    step: number;
    onChange: (value: number) => void;
    disabled?: boolean;
    compact?: boolean;
    className?: string;
}) {
    const id = useId();
    const [typed, setTyped] = useState<string | null>(null);

    return (
        <div className={cn('flex min-w-0 flex-col gap-1.5', className)}>
            <Label
                htmlFor={id}
                className={cn(
                    'text-xs text-muted-foreground',
                    compact && 'truncate text-[11px]',
                )}
            >
                {label}
            </Label>
            <div className="relative">
                <Input
                    id={id}
                    type="number"
                    inputMode="decimal"
                    value={typed ?? String(value)}
                    min={min}
                    max={max}
                    step={step}
                    onChange={(e) => {
                        const next = Number(e.target.value);

                        if (
                            e.target.value !== '' &&
                            Number.isFinite(next) &&
                            next >= min &&
                            next <= max
                        ) {
                            setTyped(null);
                            onChange(Math.round(next * 100) / 100);
                        } else {
                            setTyped(e.target.value);
                        }
                    }}
                    onBlur={() => setTyped(null)}
                    disabled={disabled}
                    className={cn(
                        'h-9 [appearance:textfield] pr-7 tabular-nums [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none',
                        compact && 'px-2 pr-5 text-xs',
                    )}
                />
                <span
                    className={cn(
                        'pointer-events-none absolute top-1/2 -translate-y-1/2 text-xs text-muted-foreground',
                        compact ? 'right-1.5' : 'right-2.5',
                    )}
                >
                    {suffix}
                </span>
            </div>
        </div>
    );
}
