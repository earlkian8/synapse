import { Link, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2, UserPen } from 'lucide-react';
import { useState } from 'react';
import { FormField } from '@/components/form-field';
import { FormSelect } from '@/components/form-select';
import {
    Modal,
    ModalBody,
    ModalContent,
    ModalFooter,
    ModalHeader,
    ModalSection,
} from '@/components/modal';
import { PersonAvatar } from '@/components/person-avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { calendarDate, money } from '../constants';
import { payrollRoutes } from '../routes';
import type { Loan, PayItem, PayItemTypeOption, PayProfile } from '../types';
import { BasisBadge, LoanStatusBadge } from './badges';

const SAVE = { preserveScroll: true, preserveState: true } as const;

/**
 * What one person is paid every run besides their salary (ADR 0118): standing
 * allowances and deductions, and the loans repaid from their pay — each loan
 * with what is left on it.
 */
export function PayProfileDialog({
    profile,
    types,
    loanTypes,
    open,
    canManage,
    canEditEmployee,
    onOpenChange,
}: {
    profile: PayProfile | null;
    types: PayItemTypeOption[];
    loanTypes: { value: string; label: string }[];
    open: boolean;
    canManage: boolean;
    canEditEmployee: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    if (!profile) {
        return null;
    }

    return (
        <Modal open={open} onOpenChange={onOpenChange}>
            <ModalContent size="2xl">
                <ModalHeader
                    icon={
                        <PersonAvatar
                            name={profile.name}
                            initials={profile.initials}
                            photo={profile.photo}
                            className="size-10"
                        />
                    }
                    title={profile.name}
                    description={
                        [
                            profile.employee_no,
                            profile.position,
                            profile.department,
                        ]
                            .filter(Boolean)
                            .join(', ') || 'Employee'
                    }
                    meta={
                        <>
                            <BasisBadge basis={profile.pay_basis} />
                            <span className="text-xs text-muted-foreground">
                                {profile.rate
                                    ? `${money(profile.rate)} ${profile.pay_basis === 'daily' ? 'a day' : 'a month'}`
                                    : 'No salary on their record, so they are left out of payroll'}
                            </span>
                        </>
                    }
                />
                <ModalBody className="space-y-7">
                    <Items
                        profile={profile}
                        types={types}
                        canManage={canManage}
                    />
                    <Loans
                        profile={profile}
                        loanTypes={loanTypes}
                        canManage={canManage}
                    />
                </ModalBody>
                <ModalFooter className="justify-between">
                    {canEditEmployee ? (
                        <Button variant="ghost" size="sm" asChild>
                            <Link href={payrollRoutes.employee(profile.id)}>
                                <UserPen className="size-4" />
                                Salary and bank details
                            </Link>
                        </Button>
                    ) : (
                        <span />
                    )}
                    <Button
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Done
                    </Button>
                </ModalFooter>
            </ModalContent>
        </Modal>
    );
}

// ── Standing pay items ──────────────────────────────────────────────────────

function Items({
    profile,
    types,
    canManage,
}: {
    profile: PayProfile;
    types: PayItemTypeOption[];
    canManage: boolean;
}) {
    const [editing, setEditing] = useState<PayItem | null>(null);
    const blank = {
        pay_item_type_id: '',
        amount: '',
        starts_on: '',
        ends_on: '',
        note: '',
    };
    const form = useForm(blank);

    const edit = (item: PayItem) => {
        setEditing(item);
        form.clearErrors();
        form.setData({
            pay_item_type_id: String(item.pay_item_type_id),
            amount: String(item.amount),
            starts_on: item.starts_on ?? '',
            ends_on: item.ends_on ?? '',
            note: item.note ?? '',
        });
    };

    const cancel = () => {
        setEditing(null);
        form.setData(blank);
        form.clearErrors();
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((d) => ({
            pay_item_type_id: Number(d.pay_item_type_id),
            amount: d.amount,
            starts_on: d.starts_on || null,
            ends_on: d.ends_on || null,
            note: d.note || null,
        }));

        const done = { ...SAVE, onSuccess: cancel };

        if (editing) {
            form.put(payrollRoutes.item(editing.id), done);
        } else {
            form.post(payrollRoutes.itemStore(profile.id), done);
        }
    };

    const remove = (item: PayItem) =>
        router.delete(payrollRoutes.item(item.id), SAVE);

    return (
        <ModalSection
            title="Every run"
            hint="Allowances and deductions paid or taken on every regular payroll while in force."
        >
            {profile.items.length === 0 ? (
                <p className="rounded-lg border border-dashed border-border px-3 py-4 text-center text-sm text-muted-foreground">
                    No standing allowances or deductions.
                </p>
            ) : (
                <ul className="divide-y divide-border rounded-lg border border-border">
                    {profile.items.map((item) => (
                        <li
                            key={item.id}
                            className={cn(
                                'flex items-center gap-3 px-3 py-2',
                                editing?.id === item.id &&
                                    'bg-[#0ABFBF]/[0.05]',
                            )}
                        >
                            <span
                                aria-hidden
                                className={cn(
                                    'size-1.5 shrink-0 rounded-full',
                                    item.kind === 'deduction'
                                        ? 'bg-rose-500'
                                        : 'bg-emerald-500',
                                )}
                            />
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium">
                                    {item.name}
                                    <span className="ml-1.5 text-xs font-normal text-muted-foreground">
                                        {item.kind === 'deduction'
                                            ? 'Deduction'
                                            : item.is_taxable
                                              ? 'Taxable allowance'
                                              : 'Tax-free allowance'}
                                    </span>
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    {item.starts_on || item.ends_on
                                        ? `${item.starts_on ? calendarDate(item.starts_on) : 'Any time'} to ${item.ends_on ? calendarDate(item.ends_on) : 'no end'}`
                                        : 'No end date'}
                                    {item.note ? `, ${item.note}` : ''}
                                </p>
                            </div>
                            <span className="text-sm font-medium tabular-nums">
                                {item.kind === 'deduction' ? '−' : ''}
                                {money(item.amount)}
                            </span>
                            {canManage && (
                                <span className="flex">
                                    <IconButton
                                        label={`Edit ${item.name}`}
                                        onClick={() => edit(item)}
                                    >
                                        <Pencil className="size-3.5" />
                                    </IconButton>
                                    <IconButton
                                        label={`Remove ${item.name}`}
                                        onClick={() => remove(item)}
                                    >
                                        <Trash2 className="size-3.5" />
                                    </IconButton>
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {canManage &&
                (types.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Add the kinds of allowance and deduction you use in{' '}
                        <Link
                            href={payrollRoutes.settings}
                            className="font-medium text-foreground underline underline-offset-2"
                        >
                            Payroll Settings
                        </Link>{' '}
                        first.
                    </p>
                ) : (
                    <form
                        onSubmit={submit}
                        className="grid gap-3 rounded-lg border border-dashed border-border p-3 sm:grid-cols-2"
                    >
                        <FormField
                            label="Item"
                            required
                            error={form.errors.pay_item_type_id}
                        >
                            <FormSelect
                                value={form.data.pay_item_type_id}
                                onChange={(v) =>
                                    form.setData('pay_item_type_id', v)
                                }
                                placeholder="Choose…"
                                options={types.map((t) => ({
                                    value: String(t.id),
                                    label: `${t.name} (${t.kind === 'deduction' ? 'deduction' : t.is_taxable ? 'taxable' : 'tax-free'})`,
                                }))}
                            />
                        </FormField>
                        <FormField
                            label="Amount each run"
                            required
                            error={form.errors.amount}
                        >
                            <Input
                                type="number"
                                inputMode="decimal"
                                min="0.01"
                                step="0.01"
                                value={form.data.amount}
                                onChange={(e) =>
                                    form.setData('amount', e.target.value)
                                }
                                placeholder="0.00"
                            />
                        </FormField>
                        <FormField label="From" error={form.errors.starts_on}>
                            <Input
                                type="date"
                                value={form.data.starts_on}
                                onChange={(e) =>
                                    form.setData('starts_on', e.target.value)
                                }
                            />
                        </FormField>
                        <FormField label="Until" error={form.errors.ends_on}>
                            <Input
                                type="date"
                                value={form.data.ends_on}
                                onChange={(e) =>
                                    form.setData('ends_on', e.target.value)
                                }
                            />
                        </FormField>
                        <FormField
                            label="Note"
                            error={form.errors.note}
                            className="sm:col-span-2"
                        >
                            <Input
                                value={form.data.note}
                                onChange={(e) =>
                                    form.setData('note', e.target.value)
                                }
                                maxLength={255}
                                placeholder="Optional"
                            />
                        </FormField>
                        <div className="flex justify-end gap-2 sm:col-span-2">
                            {editing && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={cancel}
                                >
                                    Cancel
                                </Button>
                            )}
                            <Button
                                type="submit"
                                size="sm"
                                disabled={
                                    form.processing ||
                                    !form.data.pay_item_type_id ||
                                    !form.data.amount
                                }
                            >
                                {form.processing ? (
                                    <Spinner />
                                ) : (
                                    !editing && <Plus className="size-4" />
                                )}
                                {editing ? 'Save item' : 'Add item'}
                            </Button>
                        </div>
                    </form>
                ))}
        </ModalSection>
    );
}

// ── Loans ───────────────────────────────────────────────────────────────────

function Loans({
    profile,
    loanTypes,
    canManage,
}: {
    profile: PayProfile;
    loanTypes: { value: string; label: string }[];
    canManage: boolean;
}) {
    const [editing, setEditing] = useState<Loan | null>(null);
    const blank = {
        type: '',
        reference_no: '',
        principal: '',
        amortization: '',
        starts_on: '',
        note: '',
    };
    const form = useForm(blank);

    const edit = (loan: Loan) => {
        setEditing(loan);
        form.clearErrors();
        form.setData({
            type: loan.type,
            reference_no: loan.reference_no ?? '',
            principal: String(loan.principal),
            amortization: String(loan.amortization),
            starts_on: loan.starts_on,
            note: loan.note ?? '',
        });
    };

    const cancel = () => {
        setEditing(null);
        form.setData(blank);
        form.clearErrors();
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((d) => ({
            ...d,
            reference_no: d.reference_no || null,
            note: d.note || null,
        }));

        const done = { ...SAVE, onSuccess: cancel };

        if (editing) {
            form.patch(payrollRoutes.loan(editing.id), done);
        } else {
            form.post(payrollRoutes.loanStore(profile.id), done);
        }
    };

    const setStatus = (loan: Loan, status: 'active' | 'stopped') =>
        router.patch(payrollRoutes.loan(loan.id), { status }, SAVE);

    const remove = (loan: Loan) =>
        router.delete(payrollRoutes.loan(loan.id), SAVE);

    return (
        <ModalSection
            title="Loans"
            hint="Repaid from regular payroll, an amortization a run, until the balance is cleared. A repayment counts once its run is approved."
        >
            {profile.loans.length === 0 ? (
                <p className="rounded-lg border border-dashed border-border px-3 py-4 text-center text-sm text-muted-foreground">
                    No loans.
                </p>
            ) : (
                <ul className="space-y-2">
                    {profile.loans.map((loan) => {
                        const paid =
                            loan.principal > 0
                                ? Math.min(1, loan.repaid / loan.principal)
                                : 0;

                        return (
                            <li
                                key={loan.id}
                                className={cn(
                                    'rounded-lg border border-border px-3 py-2.5',
                                    editing?.id === loan.id &&
                                        'border-[#0ABFBF]/50',
                                )}
                            >
                                <div className="flex items-start gap-3">
                                    <div className="min-w-0 flex-1">
                                        <p className="flex flex-wrap items-center gap-2 text-sm font-medium">
                                            {loan.label}
                                            <LoanStatusBadge
                                                status={loan.status}
                                            />
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {[
                                                loan.reference_no,
                                                `from ${calendarDate(loan.starts_on)}`,
                                                `${money(loan.amortization)} a run`,
                                                loan.note,
                                            ]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </p>
                                    </div>
                                    <div className="text-right">
                                        <p className="text-sm font-semibold tabular-nums">
                                            {money(loan.balance)}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            left of {money(loan.principal)}
                                        </p>
                                    </div>
                                    {canManage && (
                                        <span className="flex">
                                            <IconButton
                                                label={`Edit ${loan.label}`}
                                                onClick={() => edit(loan)}
                                            >
                                                <Pencil className="size-3.5" />
                                            </IconButton>
                                            {!loan.has_payments && (
                                                <IconButton
                                                    label={`Delete ${loan.label}`}
                                                    onClick={() => remove(loan)}
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </IconButton>
                                            )}
                                        </span>
                                    )}
                                </div>
                                <div className="mt-2 flex items-center gap-3">
                                    <div
                                        role="meter"
                                        aria-label={`${loan.label} repaid`}
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                        aria-valuenow={Math.round(paid * 100)}
                                        className="h-2 flex-1 overflow-hidden rounded-full bg-[#0ABFBF]/15"
                                    >
                                        <div
                                            className="h-full rounded-full bg-[#0a9a9a] dark:bg-[#0aa8a8]"
                                            style={{ width: `${paid * 100}%` }}
                                        />
                                    </div>
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        {money(loan.repaid)} repaid
                                    </span>
                                    {canManage && loan.status !== 'paid' && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setStatus(
                                                    loan,
                                                    loan.status === 'active'
                                                        ? 'stopped'
                                                        : 'active',
                                                )
                                            }
                                            className="text-xs font-medium text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
                                        >
                                            {loan.status === 'active'
                                                ? 'Pause repayments'
                                                : 'Resume repayments'}
                                        </button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}

            {canManage && (
                <form
                    onSubmit={submit}
                    className="grid gap-3 rounded-lg border border-dashed border-border p-3 sm:grid-cols-2"
                >
                    <FormField label="Loan" required error={form.errors.type}>
                        <FormSelect
                            value={form.data.type}
                            onChange={(v) => form.setData('type', v)}
                            placeholder="Choose…"
                            options={loanTypes}
                        />
                    </FormField>
                    <FormField
                        label="Reference no."
                        error={form.errors.reference_no}
                    >
                        <Input
                            value={form.data.reference_no}
                            onChange={(e) =>
                                form.setData('reference_no', e.target.value)
                            }
                            maxLength={40}
                            placeholder="Optional"
                        />
                    </FormField>
                    <FormField
                        label="Amount to repay"
                        required
                        error={form.errors.principal}
                        hint="Principal with any interest."
                    >
                        <Input
                            type="number"
                            inputMode="decimal"
                            min="0.01"
                            step="0.01"
                            value={form.data.principal}
                            onChange={(e) =>
                                form.setData('principal', e.target.value)
                            }
                            placeholder="0.00"
                        />
                    </FormField>
                    <FormField
                        label="Taken each run"
                        required
                        error={form.errors.amortization}
                    >
                        <Input
                            type="number"
                            inputMode="decimal"
                            min="0.01"
                            step="0.01"
                            value={form.data.amortization}
                            onChange={(e) =>
                                form.setData('amortization', e.target.value)
                            }
                            placeholder="0.00"
                        />
                    </FormField>
                    <FormField
                        label="First repayment from"
                        required
                        error={form.errors.starts_on}
                    >
                        <Input
                            type="date"
                            value={form.data.starts_on}
                            onChange={(e) =>
                                form.setData('starts_on', e.target.value)
                            }
                        />
                    </FormField>
                    <FormField label="Note" error={form.errors.note}>
                        <Input
                            value={form.data.note}
                            onChange={(e) =>
                                form.setData('note', e.target.value)
                            }
                            maxLength={255}
                            placeholder="Optional"
                        />
                    </FormField>
                    <div className="flex justify-end gap-2 sm:col-span-2">
                        {editing && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={cancel}
                            >
                                Cancel
                            </Button>
                        )}
                        <Button
                            type="submit"
                            size="sm"
                            disabled={
                                form.processing ||
                                !form.data.type ||
                                !form.data.principal ||
                                !form.data.amortization ||
                                !form.data.starts_on
                            }
                        >
                            {form.processing ? (
                                <Spinner />
                            ) : (
                                !editing && <Plus className="size-4" />
                            )}
                            {editing ? 'Save loan' : 'Add loan'}
                        </Button>
                    </div>
                </form>
            )}
        </ModalSection>
    );
}

function IconButton({
    label,
    onClick,
    children,
}: {
    label: string;
    onClick: () => void;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-label={label}
            className="rounded p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
        >
            {children}
        </button>
    );
}
