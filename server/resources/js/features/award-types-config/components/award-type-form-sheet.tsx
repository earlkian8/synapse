import { useForm } from '@inertiajs/react';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { AWARD_COLOR_PRESETS } from '@/features/awards/constants';
import type { AwardType } from '@/features/awards/types';
import {
    CERTIFICATE_DESIGN_HINT,
    CertificateDesignSelect,
} from '@/features/certificate-designs/components/certificate-design-select';
import type { CertificateDesignOption } from '@/features/certificate-designs/types';
import { cn } from '@/lib/utils';
import { awardTypesConfigRoutes } from '../routes';

type Props = {
    type: AwardType | null;
    /** The company's award certificate designs (ADR 0111). */
    designs: CertificateDesignOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

export function AwardTypeFormSheet({
    type,
    designs,
    open,
    onOpenChange,
}: Props) {
    const isEditing = Boolean(type);

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="right"
                className="w-full gap-0 overflow-y-auto p-0 sm:max-w-md"
            >
                <SheetHeader className="border-b border-border px-6 py-4">
                    <SheetTitle>
                        {isEditing ? 'Edit award type' : 'New award type'}
                    </SheetTitle>
                    <SheetDescription>
                        A kind of recognition the organisation gives out.
                    </SheetDescription>
                </SheetHeader>

                {open && (
                    <FormBody
                        key={type?.id ?? 'new'}
                        type={type}
                        designs={designs}
                        onDone={() => onOpenChange(false)}
                    />
                )}
            </SheetContent>
        </Sheet>
    );
}

function FormBody({
    type,
    designs,
    onDone,
}: {
    type: AwardType | null;
    designs: CertificateDesignOption[];
    onDone: () => void;
}) {
    const isEditing = Boolean(type);
    const { data, setData, post, processing, errors } = useForm({
        name: type?.name ?? '',
        description: type?.description ?? '',
        color: type?.color ?? AWARD_COLOR_PRESETS[0],
        points: type?.points ? String(type.points) : '',
        accepts_nominations: type?.accepts_nominations ?? true,
        is_active: type?.is_active ?? true,
        issues_certificate: type?.issues_certificate ?? true,
        certificate_template_id: type?.certificate_template_id ?? null,
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => onDone() };

        if (isEditing && type) {
            post(awardTypesConfigRoutes.update(type.hashid), opts);
        } else {
            post(awardTypesConfigRoutes.store, opts);
        }
    };

    return (
        <form onSubmit={submit} className="flex h-full flex-col">
            <div className="flex-1 space-y-5 px-6 py-6">
                <div>
                    <Label className="mb-1.5 block">
                        Name<span className="ml-0.5 text-destructive">*</span>
                    </Label>
                    <Input
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="e.g. Employee of the Month"
                        required
                    />
                    <InputError message={errors.name} className="mt-1.5" />
                </div>

                <div>
                    <Label className="mb-2 block">Accent colour</Label>
                    <div className="flex flex-wrap gap-2">
                        {AWARD_COLOR_PRESETS.map((preset) => (
                            <button
                                key={preset}
                                type="button"
                                aria-label={preset}
                                onClick={() => setData('color', preset)}
                                className={cn(
                                    'size-7 rounded-full border-2 transition-transform',
                                    data.color === preset
                                        ? 'scale-110 border-foreground'
                                        : 'border-transparent hover:scale-105',
                                )}
                                style={{ backgroundColor: preset }}
                            />
                        ))}
                    </div>
                    <InputError message={errors.color} className="mt-1.5" />
                </div>

                <div>
                    <Label className="mb-1.5 block">Description</Label>
                    <textarea
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                        rows={3}
                        placeholder="What this recognition is for (optional)"
                        className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                    />
                    <InputError
                        message={errors.description}
                        className="mt-1.5"
                    />
                </div>

                <div>
                    <Label htmlFor="award-points" className="mb-1.5 block">
                        Points
                    </Label>
                    <Input
                        id="award-points"
                        type="number"
                        min={0}
                        max={10000}
                        value={data.points}
                        onChange={(e) => setData('points', e.target.value)}
                        placeholder="0"
                        className="w-32"
                    />
                    <p className="mt-1.5 text-xs text-muted-foreground">
                        Added to the recipient's balance when it is given, to
                        spend on rewards. Leave empty for none.
                    </p>
                    <InputError message={errors.points} className="mt-1.5" />
                </div>

                <div className="flex items-center justify-between rounded-lg border border-sidebar-border/70 px-3 py-2.5 dark:border-sidebar-border">
                    <div className="pr-3">
                        <Label className="text-sm">Open to nominations</Label>
                        <p className="text-xs text-muted-foreground">
                            Colleagues can nominate each other for it. Turn off
                            for awards the records decide, like perfect
                            attendance.
                        </p>
                    </div>
                    <Switch
                        checked={data.accepts_nominations}
                        onCheckedChange={(v) =>
                            setData('accepts_nominations', v)
                        }
                    />
                </div>

                <div className="rounded-lg border border-sidebar-border/70 px-3 py-2.5 dark:border-sidebar-border">
                    <div className="flex items-center justify-between">
                        <div className="pr-3">
                            <Label className="text-sm">
                                Comes with a certificate
                            </Label>
                            <p className="text-xs text-muted-foreground">
                                The recipient and HR can open it, download it
                                and print it.
                            </p>
                        </div>
                        <Switch
                            checked={data.issues_certificate}
                            onCheckedChange={(v) =>
                                setData('issues_certificate', v)
                            }
                            aria-label="Comes with a certificate"
                        />
                    </div>
                    {data.issues_certificate && (
                        <FormField
                            label="Design"
                            hint={CERTIFICATE_DESIGN_HINT}
                            error={errors.certificate_template_id}
                            className="mt-3"
                        >
                            <CertificateDesignSelect
                                value={data.certificate_template_id}
                                onChange={(value) =>
                                    setData('certificate_template_id', value)
                                }
                                options={designs}
                            />
                        </FormField>
                    )}
                </div>

                <div className="flex items-center justify-between rounded-lg border border-sidebar-border/70 px-3 py-2.5 dark:border-sidebar-border">
                    <div className="pr-3">
                        <Label className="text-sm">Active</Label>
                        <p className="text-xs text-muted-foreground">
                            Inactive types are hidden from the give-award
                            picker.
                        </p>
                    </div>
                    <Switch
                        checked={data.is_active}
                        onCheckedChange={(v) => setData('is_active', v)}
                    />
                </div>
            </div>

            <SheetFooter className="border-t border-border px-6 py-4">
                <div className="flex w-full items-center justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={onDone}
                        disabled={processing}
                    >
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing && <Spinner />}
                        {isEditing ? 'Save changes' : 'Create'}
                    </Button>
                </div>
            </SheetFooter>
        </form>
    );
}
