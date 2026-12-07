import { ArrowDown, ArrowUp, Plus, Trash2, UserRound } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Signatory } from '../../types';
import { Group, PicturePicker } from './controls';
import type { PanelProps } from './types';

/** The company's own signatory, from Company Profile — followed when it changes. */
const COMPANY_SIGNATORY: Signatory = {
    name: '{{company_signatory_name}}',
    title: '{{company_signatory_title}}',
    signature: null,
};

/**
 * Who signs the certificate — up to three people, each with a name, a title
 * and, if wanted, a picture of their signature.
 */
export function SignaturesPanel({
    draft,
    catalogue,
    setContent,
    errors,
    assets,
    addAsset,
    disabled,
}: PanelProps) {
    const signatories = draft.content.signatories;
    const max = catalogue.limits.signatories;

    const change = (index: number, patch: Partial<Signatory>) =>
        setContent({
            signatories: signatories.map((s, i) =>
                i === index ? { ...s, ...patch } : s,
            ),
        });

    const move = (index: number, by: -1 | 1) => {
        const next = [...signatories];
        [next[index], next[index + by]] = [next[index + by], next[index]];
        setContent({ signatories: next });
    };

    return (
        <div className="flex flex-col gap-8">
            <Group
                title="Signatures"
                hint={`Up to ${max}, in the order they sign. A name can be a field: the company’s own signatory is set in Company Profile.`}
            >
                {signatories.length === 0 && (
                    <p className="rounded-lg border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">
                        Nobody signs it. Add a signatory to give it a line to
                        sign on.
                    </p>
                )}

                <ol className="flex flex-col gap-4">
                    {signatories.map((signatory, index) => (
                        <li
                            key={index}
                            className="flex flex-col gap-3 rounded-lg border border-border p-3"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Signatory {index + 1}
                                </p>
                                <div className="flex items-center">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-7"
                                        aria-label={`Move signatory ${index + 1} up`}
                                        disabled={disabled || index === 0}
                                        onClick={() => move(index, -1)}
                                    >
                                        <ArrowUp className="size-3.5" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-7"
                                        aria-label={`Move signatory ${index + 1} down`}
                                        disabled={
                                            disabled ||
                                            index === signatories.length - 1
                                        }
                                        onClick={() => move(index, 1)}
                                    >
                                        <ArrowDown className="size-3.5" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-7 text-muted-foreground hover:text-destructive"
                                        aria-label={`Remove signatory ${index + 1}`}
                                        disabled={disabled}
                                        onClick={() =>
                                            setContent({
                                                signatories: signatories.filter(
                                                    (_, i) => i !== index,
                                                ),
                                            })
                                        }
                                    >
                                        <Trash2 className="size-3.5" />
                                    </Button>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor={`signatory-${index}-name`}>
                                        Name
                                    </Label>
                                    <Input
                                        id={`signatory-${index}-name`}
                                        value={signatory.name}
                                        maxLength={catalogue.limits.signatory}
                                        disabled={disabled}
                                        placeholder="e.g. Ana Reyes"
                                        aria-invalid={Boolean(
                                            errors[
                                                `content.signatories.${index}.name`
                                            ],
                                        )}
                                        onChange={(e) =>
                                            change(index, {
                                                name: e.target.value,
                                            })
                                        }
                                    />
                                    <InputError
                                        message={
                                            errors[
                                                `content.signatories.${index}.name`
                                            ]
                                        }
                                    />
                                </div>
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor={`signatory-${index}-title`}>
                                        Title
                                    </Label>
                                    <Input
                                        id={`signatory-${index}-title`}
                                        value={signatory.title}
                                        maxLength={catalogue.limits.signatory}
                                        disabled={disabled}
                                        placeholder="e.g. HR Manager"
                                        onChange={(e) =>
                                            change(index, {
                                                title: e.target.value,
                                            })
                                        }
                                    />
                                    <InputError
                                        message={
                                            errors[
                                                `content.signatories.${index}.title`
                                            ]
                                        }
                                    />
                                </div>
                            </div>

                            <PicturePicker
                                label="Signature"
                                shape="signature"
                                value={signatory.signature}
                                url={
                                    signatory.signature
                                        ? (assets[signatory.signature] ?? null)
                                        : null
                                }
                                onChange={(path, url) => {
                                    if (path) {
                                        addAsset(path, url);
                                    }

                                    change(index, { signature: path });
                                }}
                                error={
                                    errors[
                                        `content.signatories.${index}.signature`
                                    ]
                                }
                                disabled={disabled}
                            />
                            <p className="-mt-1 text-xs text-muted-foreground">
                                A PNG with a clear background looks best.
                            </p>
                        </li>
                    ))}
                </ol>

                {signatories.length < max && (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={disabled}
                            onClick={() =>
                                setContent({
                                    signatories: [
                                        ...signatories,
                                        {
                                            name: '',
                                            title: '',
                                            signature: null,
                                        },
                                    ],
                                })
                            }
                        >
                            <Plus className="size-4" />
                            Add a signatory
                        </Button>
                        {!signatories.some(
                            (s) => s.name === COMPANY_SIGNATORY.name,
                        ) && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={disabled}
                                onClick={() =>
                                    setContent({
                                        signatories: [
                                            ...signatories,
                                            COMPANY_SIGNATORY,
                                        ],
                                    })
                                }
                            >
                                <UserRound className="size-4" />
                                Add the company’s signatory
                            </Button>
                        )}
                    </div>
                )}
                <InputError message={errors['content.signatories']} />
            </Group>
        </div>
    );
}
