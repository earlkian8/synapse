import { ImagePlus, Loader2, X } from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import { uploadAsset } from '../../api';

/** A titled group of the editor's controls. */
export function Group({
    title,
    hint,
    children,
    className,
}: {
    title: string;
    hint?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('flex flex-col gap-3', className)}>
            <div className="flex flex-col gap-0.5">
                <h3 className="text-sm font-semibold">{title}</h3>
                {hint && (
                    <p className="text-xs text-muted-foreground">{hint}</p>
                )}
            </div>
            {children}
        </section>
    );
}

/**
 * One choice of a few, side by side — the page's orientation, a text's size.
 * A radio group to assistive technology.
 */
export function Segmented<T extends string>({
    label,
    value,
    options,
    onChange,
    disabled,
}: {
    label: string;
    value: T;
    options: readonly { value: T; label: string }[];
    onChange: (value: T) => void;
    disabled?: boolean;
}) {
    return (
        <div
            role="radiogroup"
            aria-label={label}
            className="inline-flex w-full rounded-lg bg-muted p-0.5"
        >
            {options.map((option) => {
                const selected = option.value === value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        disabled={disabled}
                        onClick={() => onChange(option.value)}
                        className={cn(
                            'flex-1 rounded-md px-2.5 py-1.5 text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50',
                            selected
                                ? 'bg-background text-foreground shadow-sm'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}

/** A labelled switch with a line on what it does. */
export function Toggle({
    label,
    hint,
    checked,
    onChange,
    disabled,
}: {
    label: string;
    hint?: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    disabled?: boolean;
}) {
    const id = useId();

    return (
        <div className="flex items-start justify-between gap-4">
            <div className="flex min-w-0 flex-col gap-0.5">
                <Label htmlFor={id} className="text-sm font-normal">
                    {label}
                </Label>
                {hint && (
                    <p className="text-xs text-muted-foreground">{hint}</p>
                )}
            </div>
            <Switch
                id={id}
                checked={checked}
                onCheckedChange={onChange}
                disabled={disabled}
            />
        </div>
    );
}

/** A colour, picked or typed as #RRGGBB. */
export function ColorInput({
    label,
    value,
    onChange,
    error,
    disabled,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    disabled?: boolean;
}) {
    const id = useId();
    // What is typed, kept while it isn't a colour yet.
    const [typed, setTyped] = useState<string | null>(null);

    return (
        <div className="flex flex-col gap-1.5">
            <Label htmlFor={id} className="text-xs text-muted-foreground">
                {label}
            </Label>
            <div className="flex items-center gap-2">
                <input
                    type="color"
                    value={value}
                    onChange={(e) => {
                        setTyped(null);
                        onChange(e.target.value.toUpperCase());
                    }}
                    disabled={disabled}
                    aria-label={`${label}: pick a colour`}
                    className="size-9 shrink-0 cursor-pointer rounded-md border border-input bg-transparent p-0.5 disabled:cursor-not-allowed [&::-webkit-color-swatch]:rounded-[5px] [&::-webkit-color-swatch]:border-0 [&::-webkit-color-swatch-wrapper]:p-0"
                />
                <Input
                    id={id}
                    value={typed ?? value}
                    onChange={(e) => {
                        const next = e.target.value.trim();
                        const hex = next.startsWith('#') ? next : `#${next}`;

                        if (/^#[0-9A-Fa-f]{6}$/.test(hex)) {
                            setTyped(null);
                            onChange(hex.toUpperCase());
                        } else {
                            setTyped(e.target.value);
                        }
                    }}
                    onBlur={() => setTyped(null)}
                    maxLength={7}
                    spellCheck={false}
                    disabled={disabled}
                    className="h-9 font-mono text-xs uppercase"
                />
            </div>
            <InputError message={error} />
        </div>
    );
}

/**
 * A picture for the design, uploaded as soon as it is chosen so the preview
 * shows it at once.
 */
export function PicturePicker({
    label,
    value,
    url,
    onChange,
    shape = 'wide',
    error,
    disabled,
}: {
    label: string;
    /** The picture's path, or null for none. */
    value: string | null;
    url: string | null;
    onChange: (path: string | null, url: string | null) => void;
    shape?: 'wide' | 'signature';
    error?: string;
    disabled?: boolean;
}) {
    const id = useId();
    const [uploading, setUploading] = useState(false);
    const [failed, setFailed] = useState<string | null>(null);

    const choose = async (file: File | undefined) => {
        if (!file) {
            return;
        }

        setUploading(true);
        setFailed(null);
        const outcome = await uploadAsset(
            file,
            shape === 'signature' ? 'signature' : 'background',
        );
        setUploading(false);

        if (outcome.ok) {
            onChange(outcome.value.path, outcome.value.url);
        } else {
            setFailed(outcome.message);
        }
    };

    return (
        <div className="flex flex-col gap-1.5">
            <div
                className={cn(
                    'relative flex items-center justify-center overflow-hidden rounded-lg border border-dashed border-input bg-muted/40',
                    shape === 'signature' ? 'h-16' : 'h-24',
                )}
            >
                {value && url ? (
                    <img
                        src={url}
                        alt={label}
                        className={cn(
                            'size-full',
                            shape === 'signature'
                                ? 'object-contain p-2'
                                : 'object-cover',
                        )}
                    />
                ) : (
                    <span className="text-xs text-muted-foreground">
                        {uploading ? 'Uploading…' : 'No picture'}
                    </span>
                )}
                {uploading && (
                    <span className="absolute inset-0 flex items-center justify-center bg-background/70">
                        <Loader2 className="size-4 animate-spin" />
                    </span>
                )}
            </div>
            <div className="flex items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={disabled || uploading}
                    asChild
                >
                    <label htmlFor={id} className="cursor-pointer">
                        <ImagePlus className="size-4" />
                        {value ? 'Replace' : `Upload ${label.toLowerCase()}`}
                    </label>
                </Button>
                <input
                    id={id}
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    className="sr-only"
                    disabled={disabled || uploading}
                    onChange={(e) => {
                        void choose(e.target.files?.[0]);
                        e.target.value = '';
                    }}
                />
                {value && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        disabled={disabled}
                        onClick={() => onChange(null, null)}
                    >
                        <X className="size-4" />
                        Remove
                    </Button>
                )}
            </div>
            <InputError message={failed ?? error} />
        </div>
    );
}
