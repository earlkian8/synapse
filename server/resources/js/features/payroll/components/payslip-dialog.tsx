import { router, useForm } from '@inertiajs/react';
import {
    CalendarClock,
    ChevronLeft,
    ChevronRight,
    FileDown,
    Plus,
    RefreshCw,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { FormField } from '@/components/form-field';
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
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { calendarDate, WARNINGS, warningLabel } from '../constants';
import { payrollRoutes } from '../routes';
import type { Payslip, PayslipLine, PayslipRow } from '../types';
import { BasisBadge } from './badges';
import { PayslipFacts, PayslipLedger, PayslipRates } from './payslip-ledger';

/**
 * One payslip whole, for HR (ADR 0118): the ledger, what to look at, and —
 * while the run is a draft — adjustments, a fresh look at this one person, or
 * taking them out of the run. The arrows step through the run's payslips in
 * the register's order.
 */
export function PayslipDialog({
    payslip,
    row,
    open,
    editable,
    previous,
    next,
    onOpenChange,
    onStep,
    onRemove,
}: {
    payslip: Payslip | null;
    row: PayslipRow | null;
    open: boolean;
    editable: boolean;
    previous: string | null;
    next: string | null;
    onOpenChange: (open: boolean) => void;
    onStep: (hashid: string) => void;
    onRemove: (row: PayslipRow) => void;
}) {
    const [removing, setRemoving] = useState<number | null>(null);
    const [recomputing, setRecomputing] = useState(false);

    if (!payslip) {
        return null;
    }

    const name = payslip.employee.name ?? row?.name ?? 'Employee';

    const removeLine = (line: PayslipLine) =>
        router.delete(payrollRoutes.lineDestroy(line.id), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setRemoving(line.id),
            onFinish: () => setRemoving(null),
        });

    const recompute = () =>
        router.post(
            payrollRoutes.payslipRecompute(payslip.hashid),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setRecomputing(true),
                onFinish: () => setRecomputing(false),
            },
        );

    return (
        <Modal open={open} onOpenChange={onOpenChange}>
            <ModalContent size="2xl">
                <ModalHeader
                    icon={
                        <PersonAvatar
                            name={name}
                            initials={row?.initials ?? name.slice(0, 1)}
                            photo={row?.photo ?? null}
                            className="size-10"
                        />
                    }
                    title={name}
                    description={
                        [
                            payslip.employee.employee_no,
                            payslip.employee.position,
                            payslip.employee.department,
                        ]
                            .filter(Boolean)
                            .join(', ') || 'Payslip'
                    }
                    meta={
                        <>
                            <BasisBadge basis={payslip.pay_basis} />
                            <span className="text-xs text-muted-foreground">
                                {payslip.run.reference},{' '}
                                {calendarDate(payslip.period_start)} to{' '}
                                {calendarDate(payslip.period_end)}
                            </span>
                            {payslip.run.status === 'released' && (
                                <span className="text-xs text-muted-foreground">
                                    {payslip.viewed_at
                                        ? 'Seen by the employee'
                                        : 'Not opened by the employee yet'}
                                </span>
                            )}
                        </>
                    }
                />

                <ModalBody className="space-y-6">
                    {payslip.warnings.length > 0 && (
                        <ul className="space-y-1.5">
                            {payslip.warnings.map((warning, index) => {
                                const level =
                                    WARNINGS[warning.code]?.level ?? 'check';

                                return (
                                    <li
                                        key={`${warning.code}-${index}`}
                                        className={cn(
                                            'flex gap-2.5 rounded-lg border px-3 py-2 text-sm',
                                            level === 'block'
                                                ? 'border-rose-500/30 bg-rose-500/5'
                                                : level === 'check'
                                                  ? 'border-amber-500/30 bg-amber-500/5'
                                                  : 'border-border bg-muted/40',
                                        )}
                                    >
                                        <TriangleAlert
                                            className={cn(
                                                'mt-0.5 size-4 shrink-0',
                                                level === 'block'
                                                    ? 'text-rose-600 dark:text-rose-400'
                                                    : level === 'check'
                                                      ? 'text-amber-600 dark:text-amber-400'
                                                      : 'text-muted-foreground',
                                            )}
                                        />
                                        <span>
                                            <span className="font-medium">
                                                {warningLabel(warning.code)}.
                                            </span>{' '}
                                            <span className="text-muted-foreground">
                                                {warning.message}
                                            </span>
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    <PayslipLedger
                        payslip={payslip}
                        onRemoveLine={editable ? removeLine : undefined}
                        removing={removing}
                    />

                    {editable && <AdjustmentForm hashid={payslip.hashid} />}

                    <ModalSection title="The days behind it">
                        <PayslipFacts payslip={payslip} />
                    </ModalSection>

                    <ModalSection title="Rates and the company’s share">
                        <PayslipRates payslip={payslip} />
                    </ModalSection>
                </ModalBody>

                <ModalFooter className="justify-between">
                    <div className="flex items-center gap-1">
                        <Button
                            variant="outline"
                            size="icon"
                            className="size-8"
                            disabled={!previous}
                            onClick={() => previous && onStep(previous)}
                            aria-label="Previous payslip"
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            className="size-8"
                            disabled={!next}
                            onClick={() => next && onStep(next)}
                            aria-label="Next payslip"
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {editable && row && (
                            <Button
                                variant="ghost"
                                size="sm"
                                className="text-rose-600 hover:text-rose-700 dark:text-rose-400"
                                onClick={() => onRemove(row)}
                            >
                                <Trash2 className="size-4" />
                                Remove from run
                            </Button>
                        )}
                        {editable && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={recompute}
                                disabled={recomputing}
                            >
                                {recomputing ? (
                                    <Spinner />
                                ) : (
                                    <RefreshCw className="size-4" />
                                )}
                                Recompute
                            </Button>
                        )}
                        {payslip.employee_id !== null &&
                            payslip.run.kind !== 'thirteenth_month' && (
                                <Button variant="outline" size="sm" asChild>
                                    <a
                                        href={payrollRoutes.timeRecord(
                                            payslip.employee_id,
                                            'pdf',
                                            payslip.period_start,
                                            payslip.period_end,
                                        )}
                                        target="_blank"
                                        rel="noopener"
                                        title="The daily time record behind this payslip"
                                    >
                                        <CalendarClock className="size-4" />
                                        DTR
                                    </a>
                                </Button>
                            )}
                        <Button variant="outline" size="sm" asChild>
                            <a href={payrollRoutes.payslipPdf(payslip.hashid)}>
                                <FileDown className="size-4" />
                                PDF
                            </a>
                        </Button>
                    </div>
                </ModalFooter>
            </ModalContent>
        </Modal>
    );
}

/** Add an earning or a deduction by hand; the payslip is worked out around it. */
function AdjustmentForm({ hashid }: { hashid: string }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        kind: 'earning' as 'earning' | 'deduction',
        label: '',
        amount: '',
        is_taxable: true,
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        post(payrollRoutes.lineStore(hashid), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => reset('label', 'amount'),
        });
    };

    return (
        <ModalSection
            title="Add an adjustment"
            hint="A one-off earning or deduction on this payslip only. Contributions and tax are worked out again around it."
        >
            <form
                onSubmit={submit}
                className="grid items-end gap-3 rounded-lg border border-dashed border-border p-3 sm:grid-cols-[auto_1fr_9rem_auto]"
            >
                <div className="inline-flex h-9 self-end rounded-md border border-border p-0.5">
                    {(['earning', 'deduction'] as const).map((kind) => (
                        <button
                            key={kind}
                            type="button"
                            onClick={() => setData('kind', kind)}
                            aria-pressed={data.kind === kind}
                            className={cn(
                                'rounded px-2.5 text-sm font-medium transition-colors',
                                data.kind === kind
                                    ? 'bg-[#0ABFBF]/10 text-[#08767c] dark:text-[#0ABFBF]'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {kind === 'earning' ? 'Earning' : 'Deduction'}
                        </button>
                    ))}
                </div>
                <FormField label="What it is for" error={errors.label}>
                    <Input
                        value={data.label}
                        onChange={(e) => setData('label', e.target.value)}
                        placeholder={
                            data.kind === 'earning'
                                ? 'Sales incentive, October'
                                : 'Damaged laptop charger'
                        }
                        maxLength={120}
                    />
                </FormField>
                <FormField label="Amount" error={errors.amount}>
                    <Input
                        type="number"
                        inputMode="decimal"
                        min="0.01"
                        step="0.01"
                        value={data.amount}
                        onChange={(e) => setData('amount', e.target.value)}
                        placeholder="0.00"
                    />
                </FormField>
                <Button
                    type="submit"
                    disabled={processing || !data.label || !data.amount}
                >
                    {processing ? <Spinner /> : <Plus className="size-4" />}
                    Add
                </Button>
                {data.kind === 'earning' && (
                    <label className="flex items-center gap-2 text-sm text-muted-foreground sm:col-span-4">
                        <Checkbox
                            checked={data.is_taxable}
                            onCheckedChange={(v) =>
                                setData('is_taxable', v === true)
                            }
                        />
                        Taxable
                    </label>
                )}
            </form>
        </ModalSection>
    );
}
