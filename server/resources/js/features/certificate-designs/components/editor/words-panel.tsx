import { Braces } from 'lucide-react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { TEXT_FIELDS } from '../../constants';
import type { TextKey } from '../../constants';
import { Group } from './controls';
import type { PanelProps } from './types';

const FIELD = /\{\{\s*([a-z_]+)\s*\}\}/g;

type Element = HTMLInputElement | HTMLTextAreaElement;

/**
 * What the certificate says. Every text can carry fields — `{{recipient_name}}`
 * — that are filled from each certificate's record when it prints; the list
 * under the texts puts one where the cursor is.
 */
export function WordsPanel({
    draft,
    catalogue,
    setContent,
    errors,
    disabled,
}: PanelProps) {
    const fields = catalogue.fields[draft.kind];
    const known = new Set(fields.map((f) => f.key));
    const elements = useRef<Partial<Record<TextKey, Element | null>>>({});
    const [target, setTarget] = useState<TextKey>('body');

    const insert = (field: string) => {
        const element = elements.current[target];
        const value = draft.content[target];
        const token = `{{${field}}}`;
        const start = element?.selectionStart ?? value.length;
        const end = element?.selectionEnd ?? value.length;

        setContent({
            [target]: value.slice(0, start) + token + value.slice(end),
        });

        // Back to where it was typed, after the token.
        window.requestAnimationFrame(() => {
            element?.focus();
            element?.setSelectionRange(
                start + token.length,
                start + token.length,
            );
        });
    };

    return (
        <div className="flex flex-col gap-8">
            <Group
                title="Words"
                hint="Fields in double braces are filled in for each person. The preview fills them with a sample person."
            >
                {TEXT_FIELDS.map((text) => {
                    const value = draft.content[text.key];
                    const unknown = [...value.matchAll(FIELD)]
                        .map((m) => m[1])
                        .filter((f) => !known.has(f));
                    const limit = catalogue.limits[text.key];
                    const common = {
                        id: `certificate-${text.key}`,
                        value,
                        disabled,
                        maxLength: limit,
                        onFocus: () => setTarget(text.key),
                        'aria-invalid': Boolean(errors[`content.${text.key}`]),
                        'aria-describedby': `certificate-${text.key}-hint`,
                    };

                    return (
                        <div key={text.key} className="flex flex-col gap-1.5">
                            <div className="flex items-baseline justify-between gap-3">
                                <Label htmlFor={common.id}>{text.label}</Label>
                                {value.length > limit * 0.8 && (
                                    <span className="text-[11px] text-muted-foreground tabular-nums">
                                        {value.length}/{limit}
                                    </span>
                                )}
                            </div>
                            {text.rows === 1 ? (
                                <Input
                                    {...common}
                                    ref={(node) => {
                                        elements.current[text.key] = node;
                                    }}
                                    onChange={(e) =>
                                        setContent({
                                            [text.key]: e.target.value,
                                        })
                                    }
                                />
                            ) : (
                                <textarea
                                    {...common}
                                    ref={(node) => {
                                        elements.current[text.key] = node;
                                    }}
                                    rows={text.rows}
                                    onChange={(e) =>
                                        setContent({
                                            [text.key]: e.target.value,
                                        })
                                    }
                                    className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive"
                                />
                            )}
                            <p
                                id={`certificate-${text.key}-hint`}
                                className="text-xs text-muted-foreground"
                            >
                                {text.hint}
                            </p>
                            {unknown.length > 0 && (
                                <p className="text-xs text-amber-700 dark:text-amber-400">
                                    {unknown.map((f) => `{{${f}}}`).join(', ')}{' '}
                                    {unknown.length === 1
                                        ? 'isn’t a field'
                                        : 'aren’t fields'}{' '}
                                    this certificate can fill.
                                </p>
                            )}
                            <InputError
                                message={errors[`content.${text.key}`]}
                            />
                        </div>
                    );
                })}
            </Group>

            <Group
                title="Fields"
                hint={
                    <>
                        Puts a field into{' '}
                        <span className="font-medium text-foreground">
                            {TEXT_FIELDS.find((t) => t.key === target)?.label}
                        </span>
                        , where the cursor is.
                    </>
                }
            >
                <ul className="flex flex-wrap gap-1.5">
                    {fields.map((field) => (
                        <li key={field.key}>
                            <button
                                type="button"
                                disabled={disabled}
                                // Keep the cursor in the text while choosing.
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => insert(field.key)}
                                title={`{{${field.key}}}`}
                                className={cn(
                                    'inline-flex items-center gap-1 rounded-md border border-border bg-background px-2 py-1 text-xs transition-colors hover:border-foreground/40 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50',
                                )}
                            >
                                <Braces className="size-3 text-muted-foreground" />
                                {field.label}
                            </button>
                        </li>
                    ))}
                </ul>
            </Group>
        </div>
    );
}
