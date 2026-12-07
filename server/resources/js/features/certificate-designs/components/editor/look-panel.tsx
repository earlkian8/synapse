import { Check } from 'lucide-react';
import { useId } from 'react';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { SIZE_LABELS } from '../../constants';
import type {
    CatalogueFont,
    DesignColors,
    FontRole,
    SizeKey,
} from '../../types';
import {
    ColorInput,
    Group,
    PicturePicker,
    Segmented,
    Toggle,
} from './controls';
import type { PanelProps } from './types';

const SIZE_OPTIONS = (['sm', 'md', 'lg'] as const).map((value) => ({
    value,
    label: SIZE_LABELS[value],
}));

const COLOR_LABELS: Record<keyof DesignColors, string> = {
    primary: 'Main colour',
    accent: 'Accent',
    paper: 'Paper',
    ink: 'Text',
};

const CATEGORY_LABELS: Record<CatalogueFont['category'], string> = {
    serif: 'Serif',
    display: 'Capitals',
    script: 'Script',
    sans: 'Sans serif',
};

const ROLES: {
    key: FontRole;
    label: string;
    size: 'title' | 'name' | 'body';
}[] = [
    { key: 'heading', label: 'Title', size: 'title' },
    { key: 'name', label: 'Name', size: 'name' },
    { key: 'body', label: 'Text', size: 'body' },
];

/**
 * How the page looks: its colours, its faces and their sizes, a picture
 * behind it, the logo and the seal.
 */
export function LookPanel({
    draft,
    catalogue,
    setDesign,
    errors,
    assets,
    addAsset,
    disabled,
}: PanelProps) {
    const { design } = draft;
    const palette = catalogue.palettes.find((p) =>
        (['primary', 'accent', 'paper', 'ink'] as const).every(
            (key) => p[key].toUpperCase() === design.colors[key].toUpperCase(),
        ),
    );

    return (
        <div className="flex flex-col gap-8">
            <Group
                title="Colours"
                hint="Start from a scheme, then change any colour on its own."
            >
                <div
                    role="radiogroup"
                    aria-label="Colour scheme"
                    className="flex flex-wrap gap-2"
                >
                    {catalogue.palettes.map((p) => {
                        const selected = p.key === palette?.key;

                        return (
                            <button
                                key={p.key}
                                type="button"
                                role="radio"
                                aria-checked={selected}
                                aria-label={p.label}
                                title={p.label}
                                disabled={disabled}
                                onClick={() =>
                                    setDesign({
                                        colors: {
                                            primary: p.primary,
                                            accent: p.accent,
                                            paper: p.paper,
                                            ink: p.ink,
                                        },
                                    })
                                }
                                className={cn(
                                    'relative flex h-9 w-14 overflow-hidden rounded-md ring-1 ring-black/10 transition-transform focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-60',
                                    selected
                                        ? 'ring-2 ring-foreground ring-offset-2 ring-offset-background'
                                        : 'hover:scale-[1.04]',
                                )}
                                style={{ backgroundColor: p.paper }}
                            >
                                <span
                                    className="w-1/2"
                                    style={{ backgroundColor: p.primary }}
                                />
                                <span
                                    className="mt-auto h-1/3 w-1/4"
                                    style={{ backgroundColor: p.accent }}
                                />
                                {selected && (
                                    <Check
                                        className="absolute top-1 right-1 size-3"
                                        style={{ color: p.ink }}
                                    />
                                )}
                            </button>
                        );
                    })}
                </div>
                <div className="grid grid-cols-2 gap-3">
                    {(['primary', 'accent', 'paper', 'ink'] as const).map(
                        (key) => (
                            <ColorInput
                                key={key}
                                label={COLOR_LABELS[key]}
                                value={design.colors[key]}
                                onChange={(value) =>
                                    setDesign({
                                        colors: {
                                            ...design.colors,
                                            [key]: value,
                                        },
                                    })
                                }
                                error={errors[`design.colors.${key}`]}
                                disabled={disabled}
                            />
                        ),
                    )}
                </div>
            </Group>

            <Group
                title="Type"
                hint="Script and capital faces are for the title and the name; the text needs a serif or a sans."
            >
                {ROLES.map((role) => (
                    <div
                        key={role.key}
                        className="grid grid-cols-[minmax(0,1fr)_8.5rem] items-end gap-2"
                    >
                        <FontSelect
                            label={role.label}
                            value={design.fonts[role.key]}
                            fonts={catalogue.fonts.filter(
                                (f) => role.key !== 'body' || f.body,
                            )}
                            onChange={(font) =>
                                setDesign({
                                    fonts: {
                                        ...design.fonts,
                                        [role.key]: font,
                                    },
                                })
                            }
                            disabled={disabled}
                        />
                        <SizeSelect
                            label={`${role.label} size`}
                            value={design.sizes[role.size]}
                            onChange={(size) =>
                                setDesign({
                                    sizes: {
                                        ...design.sizes,
                                        [role.size]: size,
                                    },
                                })
                            }
                            disabled={disabled}
                        />
                    </div>
                ))}
            </Group>

            <Group
                title="Background picture"
                hint="Faded behind everything, cropped to fill the page. A texture or a watermark works best."
            >
                <PicturePicker
                    label="Background"
                    value={design.background.image}
                    url={
                        design.background.image
                            ? (assets[design.background.image] ?? null)
                            : null
                    }
                    onChange={(path, url) => {
                        if (path) {
                            addAsset(path, url);
                        }

                        setDesign({
                            background: { ...design.background, image: path },
                        });
                    }}
                    error={errors['design.background.image']}
                    disabled={disabled}
                />
                {design.background.image && (
                    <Strength
                        value={design.background.opacity}
                        onChange={(opacity) =>
                            setDesign({
                                background: { ...design.background, opacity },
                            })
                        }
                        disabled={disabled}
                    />
                )}
            </Group>

            <Group
                title="Logo and seal"
                hint="The logo is your company’s, from Company Profile."
            >
                <Toggle
                    label="Show the logo"
                    checked={design.logo.show}
                    onChange={(show) =>
                        setDesign({ logo: { ...design.logo, show } })
                    }
                    disabled={disabled}
                />
                {design.logo.show && (
                    <Segmented<SizeKey>
                        label="Logo size"
                        value={design.logo.size}
                        options={SIZE_OPTIONS}
                        onChange={(size) =>
                            setDesign({ logo: { ...design.logo, size } })
                        }
                        disabled={disabled}
                    />
                )}
                <Toggle
                    label="Show a seal"
                    hint="A ring in your colours between the signatures. Letters don’t carry one."
                    checked={design.seal.show}
                    onChange={(show) =>
                        setDesign({ seal: { ...design.seal, show } })
                    }
                    disabled={disabled}
                />
                {design.seal.show && (
                    <SealText
                        value={design.seal.text}
                        max={catalogue.limits.seal}
                        error={errors['design.seal.text']}
                        onChange={(text) =>
                            setDesign({ seal: { ...design.seal, text } })
                        }
                        disabled={disabled}
                    />
                )}
            </Group>
        </div>
    );
}

/** A face for one role, each shown in itself. */
export function FontSelect({
    label,
    value,
    fonts,
    onChange,
    disabled,
}: {
    label: string;
    value: string;
    fonts: CatalogueFont[];
    onChange: (font: string) => void;
    disabled?: boolean;
}) {
    const id = useId();
    const categories = (['serif', 'sans', 'display', 'script'] as const).filter(
        (category) => fonts.some((f) => f.category === category),
    );
    const current = fonts.find((f) => f.key === value);

    return (
        <div className="flex min-w-0 flex-col gap-1.5">
            <Label htmlFor={id} className="text-xs text-muted-foreground">
                {label}
            </Label>
            <Select value={value} onValueChange={onChange} disabled={disabled}>
                <SelectTrigger id={id} className="w-full">
                    <SelectValue>
                        <span
                            className="truncate text-[15px]"
                            style={{ fontFamily: current?.css.family }}
                        >
                            {current?.label ?? value}
                        </span>
                    </SelectValue>
                </SelectTrigger>
                <SelectContent>
                    {categories.map((category) => (
                        <SelectGroup key={category}>
                            <SelectLabel>
                                {CATEGORY_LABELS[category]}
                            </SelectLabel>
                            {fonts
                                .filter((f) => f.category === category)
                                .map((f) => (
                                    <SelectItem key={f.key} value={f.key}>
                                        <span
                                            className="text-base"
                                            style={{ fontFamily: f.css.family }}
                                        >
                                            {f.label}
                                        </span>
                                    </SelectItem>
                                ))}
                        </SelectGroup>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

function SizeSelect({
    label,
    value,
    onChange,
    disabled,
}: {
    label: string;
    value: SizeKey;
    onChange: (size: SizeKey) => void;
    disabled?: boolean;
}) {
    return (
        <Select
            value={value}
            onValueChange={(size) => onChange(size as SizeKey)}
            disabled={disabled}
        >
            <SelectTrigger aria-label={label} className="w-full">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {SIZE_OPTIONS.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/** How strongly the background shows, as a percentage. */
function Strength({
    value,
    onChange,
    disabled,
}: {
    value: number;
    onChange: (value: number) => void;
    disabled?: boolean;
}) {
    const id = useId();

    return (
        <div className="flex flex-col gap-1.5">
            <div className="flex items-center justify-between">
                <Label htmlFor={id} className="text-xs text-muted-foreground">
                    How strongly it shows
                </Label>
                <span className="text-xs tabular-nums">{value}%</span>
            </div>
            <input
                id={id}
                type="range"
                min={0}
                max={100}
                step={1}
                value={value}
                onChange={(e) => onChange(Number(e.target.value))}
                disabled={disabled}
                className="w-full accent-foreground"
            />
        </div>
    );
}

function SealText({
    value,
    max,
    error,
    onChange,
    disabled,
}: {
    value: string;
    max: number;
    error?: string;
    onChange: (value: string) => void;
    disabled?: boolean;
}) {
    const id = useId();

    return (
        <div className="flex flex-col gap-1.5">
            <Label htmlFor={id} className="text-xs text-muted-foreground">
                In the seal
            </Label>
            <Input
                id={id}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                maxLength={max}
                placeholder="Your company’s initials"
                disabled={disabled}
                aria-invalid={Boolean(error)}
                className="w-48"
            />
            {error && <p className="text-xs text-destructive">{error}</p>}
        </div>
    );
}
