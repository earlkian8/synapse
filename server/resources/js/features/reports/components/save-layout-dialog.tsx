import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import type { LayoutMeta } from '../use-layout-actions';

/**
 * Name a layout and say who it is for (ADR 0114) — to save a new one, or to
 * rename or re-share the one on screen. Sharing with the company is offered
 * only to those who may; taking one's own layout back always is.
 */
export function SaveLayoutDialog({
    open,
    onOpenChange,
    mode,
    reportName,
    initial,
    canShare,
    processing,
    errors,
    onSubmit,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    mode: 'create' | 'edit';
    reportName: string;
    initial: LayoutMeta;
    canShare: boolean;
    processing: boolean;
    errors: Record<string, string>;
    onSubmit: (meta: LayoutMeta) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                {open && (
                    <Body
                        mode={mode}
                        reportName={reportName}
                        initial={initial}
                        canShare={canShare}
                        processing={processing}
                        errors={errors}
                        onSubmit={onSubmit}
                        onCancel={() => onOpenChange(false)}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function Body({
    mode,
    reportName,
    initial,
    canShare,
    processing,
    errors,
    onSubmit,
    onCancel,
}: {
    mode: 'create' | 'edit';
    reportName: string;
    initial: LayoutMeta;
    canShare: boolean;
    processing: boolean;
    errors: Record<string, string>;
    onSubmit: (meta: LayoutMeta) => void;
    onCancel: () => void;
}) {
    const [meta, setMeta] = useState(initial);
    // Sharing is offered to those who may — and the keeper of a shared layout may always take it back.
    const showShare = canShare || initial.shared;

    return (
        <form
            className="flex flex-col gap-5"
            onSubmit={(event) => {
                event.preventDefault();
                onSubmit(meta);
            }}
        >
            <DialogHeader>
                <DialogTitle>
                    {mode === 'create' ? 'Save layout' : 'Layout details'}
                </DialogTitle>
                <DialogDescription>
                    {mode === 'create'
                        ? `Keep these columns, headings, sort and file options for ${reportName}, to open again by name.`
                        : 'Rename this layout, or change who can use it.'}
                </DialogDescription>
            </DialogHeader>

            <div className="flex flex-col gap-1.5">
                <Label htmlFor="layout-name">Name</Label>
                <Input
                    id="layout-name"
                    value={meta.name}
                    maxLength={80}
                    autoFocus
                    placeholder="e.g. Payroll handoff"
                    onChange={(event) =>
                        setMeta({ ...meta, name: event.target.value })
                    }
                />
                <InputError message={errors.name} />
            </div>

            {showShare && (
                <ToggleRow
                    id="layout-shared"
                    label="Share with the company"
                    description="Everyone who can run this report can open it. Only you, and people who manage shared layouts, can change it."
                    checked={meta.shared}
                    disabled={!canShare && !initial.shared}
                    onChange={(shared) => setMeta({ ...meta, shared })}
                    error={errors.shared}
                />
            )}

            {mode === 'create' && (
                <ToggleRow
                    id="layout-default"
                    label="Open this report on it"
                    description="Use it whenever you open this report. You can switch back to the standard layout anytime."
                    checked={meta.makeDefault}
                    onChange={(makeDefault) =>
                        setMeta({ ...meta, makeDefault })
                    }
                />
            )}

            <DialogFooter>
                <Button type="button" variant="ghost" onClick={onCancel}>
                    Cancel
                </Button>
                <Button
                    type="submit"
                    disabled={processing || meta.name.trim() === ''}
                >
                    {processing && <Spinner />}
                    {mode === 'create' ? 'Save layout' : 'Save details'}
                </Button>
            </DialogFooter>
        </form>
    );
}

export function ToggleRow({
    id,
    label,
    description,
    checked,
    disabled,
    onChange,
    error,
}: {
    id: string;
    label: string;
    description?: string;
    checked: boolean;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
    error?: string;
}) {
    return (
        <div className="flex items-start justify-between gap-4">
            <div className="flex flex-col gap-0.5">
                <Label htmlFor={id} className="text-sm font-medium">
                    {label}
                </Label>
                {description && (
                    <p className="text-xs leading-relaxed text-muted-foreground">
                        {description}
                    </p>
                )}
                <InputError message={error} />
            </div>
            <Switch
                id={id}
                checked={checked}
                disabled={disabled}
                onCheckedChange={onChange}
                className="mt-0.5"
            />
        </div>
    );
}
