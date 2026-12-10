import { useForm } from '@inertiajs/react';
import { CalendarRange, Gift, UserRoundMinus, WalletCards } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useMemo } from 'react';
import { FormField } from '@/components/form-field';
import { FormSelect } from '@/components/form-select';
import InputError from '@/components/input-error';
import {
    Modal,
    ModalBody,
    ModalContent,
    ModalFooter,
    ModalHeader,
    ModalIcon,
    ModalSection,
} from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import { calendarDate } from '../constants';
import { payrollRoutes } from '../routes';
import type { GenerateOptions, RunKind } from '../types';
import { PersonPicker } from './person-picker';

type Who = 'everyone' | 'department' | 'people';
type Preset = 'current' | 'previous' | 'custom';

const KINDS: {
    value: RunKind;
    label: string;
    hint: string;
    icon: LucideIcon;
}[] = [
    {
        value: 'regular',
        label: 'Regular payroll',
        hint: 'Pay for a period, from attendance',
        icon: WalletCards,
    },
    {
        value: 'thirteenth_month',
        label: '13th month',
        hint: 'A twelfth of the basic pay earned',
        icon: Gift,
    },
    {
        value: 'final_pay',
        label: 'Final pay',
        hint: 'Settling with someone who left',
        icon: UserRoundMinus,
    },
];

/**
 * Generate a run in one go (ADR 0118): pick what kind, for when and for whom,
 * and every payslip is worked out from the time records. It opens ready to
 * pay everyone for the current period — one click for the usual case.
 */
export function GenerateRunDialog({
    options,
    open,
    onOpenChange,
}: {
    options: GenerateOptions;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Modal open={open} onOpenChange={onOpenChange}>
            <ModalContent size="xl">
                <ModalHeader
                    icon={
                        <ModalIcon>
                            <CalendarRange />
                        </ModalIcon>
                    }
                    title="Generate payroll"
                    description="Work out everyone’s pay from attendance, leave and their pay setup. It opens as a draft you can check and adjust before approving."
                />
                {open && (
                    <GenerateForm
                        options={options}
                        onDone={() => onOpenChange(false)}
                    />
                )}
            </ModalContent>
        </Modal>
    );
}

function GenerateForm({
    options,
    onDone,
}: {
    options: GenerateOptions;
    onDone: () => void;
}) {
    const current = options.periods[0];
    const { data, setData, post, processing, errors, transform } = useForm({
        kind: 'regular' as RunKind,
        preset: 'current' as Preset,
        period_start: current.start,
        period_end: current.end,
        pay_date: current.pay_date,
        who: 'everyone' as Who,
        department_id: '',
        employee_ids: [] as number[],
        leaver_id: '',
        contributions: true,
        withhold_tax: true,
        pay_items: true,
        loans: true,
        leave_conversion: true,
        notes: '',
    });

    const leaver = options.leavers.find((l) => String(l.id) === data.leaver_id);

    const setKind = (kind: RunKind) => {
        setData((d) => {
            if (kind === 'thirteenth_month') {
                return {
                    ...d,
                    kind,
                    period_start: options.thirteenth.start,
                    period_end: options.thirteenth.end,
                    pay_date: options.thirteenth.pay_date,
                    withhold_tax: false,
                };
            }

            if (kind === 'final_pay') {
                return { ...d, kind, withhold_tax: true, leaver_id: '' };
            }

            const preset = options.periods[0];

            return {
                ...d,
                kind,
                preset: 'current',
                period_start: preset.start,
                period_end: preset.end,
                pay_date: preset.pay_date,
                withhold_tax: true,
            };
        });
    };

    const setPreset = (preset: Preset) => {
        const period = options.periods.find((p) => p.key === preset);

        setData((d) =>
            period
                ? {
                      ...d,
                      preset,
                      period_start: period.start,
                      period_end: period.end,
                      pay_date: period.pay_date,
                  }
                : { ...d, preset },
        );
    };

    const pickLeaver = (id: string) => {
        const person = options.leavers.find((l) => String(l.id) === id);

        setData((d) => ({
            ...d,
            leaver_id: id,
            period_start: person?.period_start ?? d.period_start,
            period_end: person?.last_working_day ?? d.period_end,
            pay_date: person?.last_working_day ?? d.pay_date,
        }));
    };

    const share = options.periods.find(
        (p) => p.key === data.preset,
    )?.contribution_share;

    const pickable = useMemo(
        () =>
            options.people.map((p) => ({
                id: p.id,
                name: p.name,
                employee_no: p.employee_no,
                department: p.department,
                unavailable: p.has_salary ? null : 'No salary set',
            })),
        [options.people],
    );

    const headcount = useMemo(() => {
        const paid = options.people.filter((p) => p.has_salary);

        if (data.kind === 'final_pay') {
            return leaver ? 1 : 0;
        }

        if (data.who === 'department') {
            return paid.filter(
                (p) => String(p.department_id) === data.department_id,
            ).length;
        }

        if (data.who === 'people') {
            return data.employee_ids.length;
        }

        return paid.length;
    }, [
        options.people,
        data.kind,
        data.who,
        data.department_id,
        data.employee_ids,
        leaver,
    ]);

    const ready =
        data.period_start &&
        data.period_end &&
        data.pay_date &&
        (data.kind === 'final_pay'
            ? !!leaver
            : data.who === 'everyone' ||
              (data.who === 'department' && !!data.department_id) ||
              (data.who === 'people' && data.employee_ids.length > 0));

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        transform((d) => ({
            kind: d.kind,
            period_start: d.period_start,
            period_end: d.period_end,
            pay_date: d.pay_date,
            employee_ids:
                d.kind === 'final_pay'
                    ? [Number(d.leaver_id)]
                    : d.who === 'people'
                      ? d.employee_ids
                      : null,
            department_id:
                d.kind !== 'final_pay' && d.who === 'department'
                    ? Number(d.department_id)
                    : null,
            contributions: d.contributions,
            withhold_tax: d.withhold_tax,
            pay_items: d.pay_items,
            loans: d.loans,
            leave_conversion: d.leave_conversion,
            notes: d.notes || null,
        }));

        post(payrollRoutes.store, { onSuccess: onDone });
    };

    const kindError = errors.kind;
    const peopleError =
        errors.employee_ids ??
        errors['employee_ids.0' as keyof typeof errors] ??
        errors.department_id;

    return (
        <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
            <ModalBody className="space-y-6">
                <div
                    role="radiogroup"
                    aria-label="What to generate"
                    className="grid gap-2 sm:grid-cols-3"
                >
                    {KINDS.map((kind) => {
                        const active = data.kind === kind.value;

                        return (
                            <button
                                key={kind.value}
                                type="button"
                                role="radio"
                                aria-checked={active}
                                onClick={() => setKind(kind.value)}
                                className={cn(
                                    'flex items-start gap-3 rounded-lg border px-3 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    active
                                        ? 'border-[#0ABFBF] bg-[#0ABFBF]/[0.06]'
                                        : 'border-border hover:bg-muted/50',
                                )}
                            >
                                <kind.icon
                                    className={cn(
                                        'mt-0.5 size-4 shrink-0',
                                        active
                                            ? 'text-[#0ABFBF]'
                                            : 'text-muted-foreground',
                                    )}
                                />
                                <span className="min-w-0">
                                    <span className="block text-sm font-medium">
                                        {kind.label}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {kind.hint}
                                    </span>
                                </span>
                            </button>
                        );
                    })}
                </div>
                <InputError message={kindError} />

                {data.kind === 'final_pay' && (
                    <ModalSection
                        title="Who is leaving"
                        hint="People with an exit in Offboarding. Their last period, unused leave and a pro-rated 13th month are settled together."
                    >
                        {options.leavers.length === 0 ? (
                            <p className="rounded-lg border border-dashed border-border px-3 py-6 text-center text-sm text-muted-foreground">
                                Nobody has an exit in Offboarding yet. Start one
                                there first.
                            </p>
                        ) : (
                            <FormField
                                label="Employee"
                                required
                                error={peopleError}
                            >
                                <FormSelect
                                    value={data.leaver_id}
                                    onChange={pickLeaver}
                                    placeholder="Choose who to settle with…"
                                    options={options.leavers.map((l) => ({
                                        value: String(l.id),
                                        label: `${l.name}, last day ${calendarDate(l.last_working_day)}${l.has_final_pay ? ' (has a final pay)' : ''}`,
                                        disabled: !l.has_salary,
                                    }))}
                                />
                            </FormField>
                        )}
                    </ModalSection>
                )}

                <ModalSection
                    title={
                        data.kind === 'thirteenth_month'
                            ? 'Basic pay counted from'
                            : 'Period'
                    }
                    hint={
                        data.kind === 'regular'
                            ? `Your pay schedule is ${options.frequency_label.toLowerCase()}.`
                            : data.kind === 'thirteenth_month'
                              ? 'The basic pay in released runs that ended in these dates is counted.'
                              : undefined
                    }
                    action={
                        data.kind === 'regular' ? (
                            <div className="inline-flex rounded-md border border-border p-0.5">
                                {(
                                    [
                                        ...options.periods.map((p) => ({
                                            key: p.key,
                                            label: p.label,
                                        })),
                                        { key: 'custom', label: 'Custom' },
                                    ] as { key: Preset; label: string }[]
                                ).map((p) => (
                                    <button
                                        key={p.key}
                                        type="button"
                                        onClick={() => setPreset(p.key)}
                                        aria-pressed={data.preset === p.key}
                                        className={cn(
                                            'rounded px-2.5 py-1 text-xs font-medium transition-colors',
                                            data.preset === p.key
                                                ? 'bg-[#0ABFBF]/10 text-[#08767c] dark:text-[#0ABFBF]'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {p.label}
                                    </button>
                                ))}
                            </div>
                        ) : undefined
                    }
                >
                    <div className="grid gap-4 sm:grid-cols-3">
                        <FormField
                            label="From"
                            required
                            error={errors.period_start}
                        >
                            <Input
                                type="date"
                                value={data.period_start}
                                onChange={(e) => {
                                    setData((d) => ({
                                        ...d,
                                        period_start: e.target.value,
                                        preset: 'custom',
                                    }));
                                }}
                            />
                        </FormField>
                        <FormField
                            label="To"
                            required
                            error={errors.period_end}
                        >
                            <Input
                                type="date"
                                value={data.period_end}
                                onChange={(e) => {
                                    setData((d) => ({
                                        ...d,
                                        period_end: e.target.value,
                                        preset: 'custom',
                                    }));
                                }}
                            />
                        </FormField>
                        <FormField
                            label="Pay date"
                            required
                            error={errors.pay_date}
                        >
                            <Input
                                type="date"
                                value={data.pay_date}
                                onChange={(e) =>
                                    setData('pay_date', e.target.value)
                                }
                            />
                        </FormField>
                    </div>
                </ModalSection>

                {data.kind !== 'final_pay' && (
                    <ModalSection title="Who to pay">
                        <div className="inline-flex rounded-md border border-border p-0.5">
                            {(
                                [
                                    ['everyone', 'Everyone'],
                                    ['department', 'A department'],
                                    ['people', 'Chosen people'],
                                ] as [Who, string][]
                            ).map(([value, label]) => (
                                <button
                                    key={value}
                                    type="button"
                                    onClick={() => setData('who', value)}
                                    aria-pressed={data.who === value}
                                    className={cn(
                                        'rounded px-3 py-1 text-sm font-medium transition-colors',
                                        data.who === value
                                            ? 'bg-[#0ABFBF]/10 text-[#08767c] dark:text-[#0ABFBF]'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>

                        {data.who === 'everyone' && (
                            <p className="text-sm text-muted-foreground">
                                Everyone employed in the period who has a salary
                                on their record. Anyone already paid for these
                                dates is left out.
                            </p>
                        )}

                        {data.who === 'department' && (
                            <FormField
                                label="Department"
                                required
                                error={peopleError}
                            >
                                <FormSelect
                                    value={data.department_id}
                                    onChange={(v) =>
                                        setData('department_id', v)
                                    }
                                    placeholder="Choose a department…"
                                    options={options.departments.map((d) => ({
                                        value: String(d.id),
                                        label: d.name,
                                    }))}
                                />
                            </FormField>
                        )}

                        {data.who === 'people' && (
                            <>
                                <PersonPicker
                                    people={pickable}
                                    selected={data.employee_ids}
                                    onChange={(ids) =>
                                        setData('employee_ids', ids)
                                    }
                                />
                                <InputError message={peopleError} />
                            </>
                        )}
                    </ModalSection>
                )}

                <ModalSection title="Include">
                    <div className="divide-y divide-border rounded-lg border border-border">
                        {data.kind !== 'thirteenth_month' && (
                            <Toggle
                                label="SSS, PhilHealth and Pag-IBIG"
                                hint={
                                    data.kind === 'regular' &&
                                    data.preset !== 'custom' &&
                                    share !== undefined
                                        ? share === 0
                                            ? 'Not in this run: your settings take them on the month’s last run.'
                                            : share >= 1
                                              ? 'The whole month’s share is taken in this run.'
                                              : `${Math.round(share * 100)}% of the month’s share is taken in this run.`
                                        : 'The employee and employer shares, by the 2025 tables.'
                                }
                                checked={data.contributions}
                                onChange={(v) => setData('contributions', v)}
                            />
                        )}
                        <Toggle
                            label="Withholding tax"
                            hint={
                                data.kind === 'thirteenth_month'
                                    ? 'Only on 13th month pay above the tax-free ceiling.'
                                    : data.kind === 'final_pay'
                                      ? 'The year is settled: tax on the year’s pay less what was withheld, refunded if over.'
                                      : 'By the TRAIN table, annualised by your pay schedule.'
                            }
                            checked={data.withhold_tax}
                            onChange={(v) => setData('withhold_tax', v)}
                        />
                        {data.kind === 'regular' && (
                            <Toggle
                                label="Recurring allowances and deductions"
                                hint="Each person’s standing pay items in force in the period."
                                checked={data.pay_items}
                                onChange={(v) => setData('pay_items', v)}
                            />
                        )}
                        {data.kind !== 'thirteenth_month' && (
                            <Toggle
                                label={
                                    data.kind === 'final_pay'
                                        ? 'Settle loans in full'
                                        : 'Loan repayments'
                                }
                                hint={
                                    data.kind === 'final_pay'
                                        ? 'What is left on each loan, as far as the pay allows.'
                                        : 'Each active loan’s amortization, as far as the pay allows.'
                                }
                                checked={data.loans}
                                onChange={(v) => setData('loans', v)}
                            />
                        )}
                        {data.kind === 'final_pay' && (
                            <Toggle
                                label="Unused leave converted to cash"
                                hint="The leave types your payroll settings convert."
                                checked={data.leave_conversion}
                                onChange={(v) => setData('leave_conversion', v)}
                            />
                        )}
                    </div>
                </ModalSection>

                <FormField
                    label="Notes"
                    error={errors.notes}
                    hint="Seen by HR on the run, never on payslips."
                >
                    <Input
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        placeholder="For example: includes the Nov 30 holiday"
                        maxLength={500}
                    />
                </FormField>
            </ModalBody>

            <ModalFooter className="justify-between">
                <p className="text-sm text-muted-foreground">
                    {ready ? (
                        <>
                            {data.kind === 'final_pay'
                                ? 'Settles with'
                                : 'Pays'}{' '}
                            <span className="font-medium text-foreground">
                                {data.kind === 'final_pay'
                                    ? leaver?.name
                                    : `${headcount} ${headcount === 1 ? 'person' : 'people'}`}
                            </span>{' '}
                            for {calendarDate(data.period_start)} to{' '}
                            {calendarDate(data.period_end)}
                        </>
                    ) : (
                        'Choose who to pay.'
                    )}
                </p>
                <div className="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={onDone}
                        disabled={processing}
                    >
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing || !ready}>
                        {processing && <Spinner />}
                        {processing ? 'Working it out…' : 'Generate payroll'}
                    </Button>
                </div>
            </ModalFooter>
        </form>
    );
}

function Toggle({
    label,
    hint,
    checked,
    onChange,
}: {
    label: string;
    hint: string;
    checked: boolean;
    onChange: (value: boolean) => void;
}) {
    return (
        <label className="flex cursor-pointer items-start justify-between gap-4 px-3 py-2.5">
            <span className="min-w-0">
                <span className="block text-sm font-medium">{label}</span>
                <span className="block text-xs text-muted-foreground">
                    {hint}
                </span>
            </span>
            <Switch checked={checked} onCheckedChange={onChange} />
        </label>
    );
}
