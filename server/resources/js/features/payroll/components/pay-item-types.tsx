import { router, useForm } from '@inertiajs/react';
import { Archive, ListPlus, Pencil, Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, EmptyTableRow, TableCard } from '@/components/data-table';
import { FormField } from '@/components/form-field';
import {
    Modal,
    ModalBody,
    ModalContent,
    ModalFooter,
    ModalHeader,
    ModalIcon,
} from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { payrollRoutes } from '../routes';
import type { PayItemKind, PayItemTypeRow } from '../types';

/**
 * The kinds of allowance and deduction a company uses (ADR 0118) — rice
 * subsidy, transport, canteen — each given to people on Payroll → Pay & loans.
 * One in use is archived, never deleted, so old payslips keep their name.
 */
export function PayItemTypes({
    types,
    canManage,
}: {
    types: PayItemTypeRow[];
    canManage: boolean;
}) {
    const [editing, setEditing] = useState<PayItemTypeRow | 'new' | null>(null);
    const [archiving, setArchiving] = useState<PayItemTypeRow | null>(null);
    const [processing, setProcessing] = useState(false);

    const addStandard = () =>
        router.post(payrollRoutes.typesStandard, {}, { preserveScroll: true });

    const archive = () =>
        archiving &&
        router.delete(payrollRoutes.type(archiving.hashid), {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => {
                setProcessing(false);
                setArchiving(null);
            },
        });

    return (
        <>
            <TableCard
                title="Allowances and deductions"
                count={types.length}
                description="The standing items you give people every run. Tax-free ones stay out of taxable pay."
                actions={
                    canManage && (
                        <>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={addStandard}
                            >
                                <ListPlus className="size-4" />
                                Add the common ones
                            </Button>
                            <Button size="sm" onClick={() => setEditing('new')}>
                                <Plus className="size-4" />
                                New item
                            </Button>
                        </>
                    )
                }
            >
                <DataTable>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Item</TableHead>
                            <TableHead>Code</TableHead>
                            <TableHead>Kind</TableHead>
                            <TableHead className="text-right">People</TableHead>
                            <TableHead className="w-20" />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {types.length === 0 && (
                            <EmptyTableRow
                                colSpan={5}
                                icon={Tags}
                                title="No allowances or deductions yet"
                                description="Start from the common ones (rice subsidy, clothing, transport, canteen and more) or add your own."
                            />
                        )}
                        {types.map((type) => (
                            <TableRow
                                key={type.id}
                                className={cn(!type.is_active && 'opacity-60')}
                            >
                                <TableCell>
                                    <p className="font-medium">{type.name}</p>
                                    {type.description && (
                                        <p className="text-xs text-muted-foreground">
                                            {type.description}
                                        </p>
                                    )}
                                </TableCell>
                                <TableCell className="text-sm text-muted-foreground tabular-nums">
                                    {type.code}
                                </TableCell>
                                <TableCell className="text-sm">
                                    {type.kind === 'deduction'
                                        ? 'Deduction'
                                        : type.is_taxable
                                          ? 'Taxable allowance'
                                          : 'Tax-free allowance'}
                                    {!type.is_active && (
                                        <span className="ml-1.5 text-xs text-muted-foreground">
                                            (not offered)
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="text-right text-sm tabular-nums">
                                    {type.people || '—'}
                                </TableCell>
                                <TableCell>
                                    {canManage && (
                                        <div className="flex justify-end">
                                            <button
                                                type="button"
                                                onClick={() => setEditing(type)}
                                                aria-label={`Edit ${type.name}`}
                                                className="rounded p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                            >
                                                <Pencil className="size-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setArchiving(type)
                                                }
                                                aria-label={`Archive ${type.name}`}
                                                className="rounded p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                            >
                                                <Archive className="size-3.5" />
                                            </button>
                                        </div>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </DataTable>
            </TableCard>

            <TypeDialog type={editing} onClose={() => setEditing(null)} />

            <ConfirmDialog
                open={archiving !== null}
                onOpenChange={(open) => !open && setArchiving(null)}
                title={`Archive ${archiving?.name ?? 'this item'}?`}
                description={
                    archiving && archiving.people > 0
                        ? `${archiving.people} ${archiving.people === 1 ? 'person has' : 'people have'} it. It stops being paid or taken from the next run; past payslips keep it.`
                        : 'It is no longer offered. Past payslips keep it.'
                }
                confirmLabel="Archive"
                destructive
                processing={processing}
                onConfirm={archive}
            />
        </>
    );
}

function TypeDialog({
    type,
    onClose,
}: {
    type: PayItemTypeRow | 'new' | null;
    onClose: () => void;
}) {
    const open = type !== null;
    const existing = type !== null && type !== 'new' ? type : null;

    return (
        <Modal open={open} onOpenChange={(o) => !o && onClose()}>
            <ModalContent size="md">
                <ModalHeader
                    icon={
                        <ModalIcon>
                            <Tags />
                        </ModalIcon>
                    }
                    title={
                        existing
                            ? `Edit ${existing.name}`
                            : 'New allowance or deduction'
                    }
                    description="Give it to people on Payroll → Pay & loans, with the amount for each run."
                />
                {open && (
                    <TypeForm
                        key={existing?.id ?? 'new'}
                        type={existing}
                        onDone={onClose}
                    />
                )}
            </ModalContent>
        </Modal>
    );
}

function TypeForm({
    type,
    onDone,
}: {
    type: PayItemTypeRow | null;
    onDone: () => void;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: type?.name ?? '',
        code: type?.code ?? '',
        kind: (type?.kind ?? 'earning') as PayItemKind,
        is_taxable: type?.is_taxable ?? false,
        description: type?.description ?? '',
        is_active: type?.is_active ?? true,
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: onDone };

        if (type) {
            put(payrollRoutes.type(type.hashid), options);
        } else {
            post(payrollRoutes.typeStore, options);
        }
    };

    return (
        <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
            <ModalBody className="space-y-4">
                {!type && (
                    <div className="inline-flex rounded-md border border-border p-0.5">
                        {(['earning', 'deduction'] as const).map((kind) => (
                            <button
                                key={kind}
                                type="button"
                                onClick={() => setData('kind', kind)}
                                aria-pressed={data.kind === kind}
                                className={cn(
                                    'rounded px-3 py-1 text-sm font-medium transition-colors',
                                    data.kind === kind
                                        ? 'bg-[#0ABFBF]/10 text-[#08767c] dark:text-[#0ABFBF]'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {kind === 'earning' ? 'Allowance' : 'Deduction'}
                            </button>
                        ))}
                    </div>
                )}
                <div className="grid gap-4 sm:grid-cols-[1fr_9rem]">
                    <FormField label="Name" required error={errors.name}>
                        <Input
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            maxLength={80}
                            placeholder={
                                data.kind === 'earning'
                                    ? 'Rice subsidy'
                                    : 'Canteen'
                            }
                        />
                    </FormField>
                    <FormField label="Code" required error={errors.code}>
                        <Input
                            value={data.code}
                            onChange={(e) =>
                                setData(
                                    'code',
                                    e.target.value
                                        .toUpperCase()
                                        .replace(/[^A-Z0-9_-]/g, ''),
                                )
                            }
                            maxLength={20}
                            placeholder="RICE"
                        />
                    </FormField>
                </div>
                <FormField label="Description" error={errors.description}>
                    <Input
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                        maxLength={255}
                        placeholder="Optional"
                    />
                </FormField>
                {data.kind === 'earning' && (
                    <label className="flex cursor-pointer items-start justify-between gap-4 rounded-lg border border-border px-3 py-2.5">
                        <span>
                            <span className="block text-sm font-medium">
                                Taxable
                            </span>
                            <span className="block text-xs text-muted-foreground">
                                Off for de minimis benefits within the BIR’s
                                limits, such as rice subsidy up to ₱2,000 a
                                month.
                            </span>
                        </span>
                        <Switch
                            checked={data.is_taxable}
                            onCheckedChange={(v) => setData('is_taxable', v)}
                        />
                    </label>
                )}
                {type && (
                    <label className="flex cursor-pointer items-start justify-between gap-4 rounded-lg border border-border px-3 py-2.5">
                        <span>
                            <span className="block text-sm font-medium">
                                Offered
                            </span>
                            <span className="block text-xs text-muted-foreground">
                                Turned off, it cannot be given to anyone new;
                                those who have it keep it.
                            </span>
                        </span>
                        <Switch
                            checked={data.is_active}
                            onCheckedChange={(v) => setData('is_active', v)}
                        />
                    </label>
                )}
            </ModalBody>
            <ModalFooter>
                <Button
                    type="button"
                    variant="outline"
                    onClick={onDone}
                    disabled={processing}
                >
                    Cancel
                </Button>
                <Button
                    type="submit"
                    disabled={processing || !data.name || !data.code}
                >
                    {processing && <Spinner />}
                    {type ? 'Save' : 'Add item'}
                </Button>
            </ModalFooter>
        </form>
    );
}
