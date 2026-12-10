import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { amount, hoursFrom, money, quantity } from '../constants';
import type { Payslip, PayslipLine } from '../types';

/**
 * A payslip as a ledger: what was earned on the left, what was taken on the
 * right, and the net between them in the band below — the shape of the printed
 * slip, so the screen and the paper read alike. HR's dialog and the person's
 * own page both draw it; HR passes `onRemoveLine` to take an adjustment off a
 * draft.
 */
export function PayslipLedger({
    payslip,
    onRemoveLine,
    removing,
}: {
    payslip: Payslip;
    onRemoveLine?: (line: PayslipLine) => void;
    removing?: number | null;
}) {
    return (
        <div className="overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
            <div className="grid md:grid-cols-2 md:divide-x md:divide-border">
                <Column
                    title="Earnings"
                    lines={payslip.earnings}
                    total={payslip.gross}
                    totalLabel="Gross pay"
                    onRemoveLine={onRemoveLine}
                    removing={removing}
                />
                <Column
                    title="Deductions"
                    lines={payslip.deductions}
                    total={payslip.total_deductions}
                    totalLabel="Total deductions"
                    onRemoveLine={onRemoveLine}
                    removing={removing}
                    className="border-t border-border md:border-t-0"
                />
            </div>

            <div className="flex flex-wrap items-end justify-between gap-3 border-t-2 border-[#0ABFBF] bg-[#0F2044] px-4 py-3.5 text-white sm:px-5">
                <div>
                    <p className="text-sm font-medium text-white/80">Net pay</p>
                    <p className="text-xs text-white/60">
                        Paid on{' '}
                        {payslip.run.pay_date
                            ? longDate(payslip.run.pay_date)
                            : '—'}
                    </p>
                </div>
                <p className="text-3xl font-semibold tracking-tight">
                    {money(payslip.net)}
                </p>
            </div>
        </div>
    );
}

function Column({
    title,
    lines,
    total,
    totalLabel,
    onRemoveLine,
    removing,
    className,
}: {
    title: string;
    lines: PayslipLine[];
    total: number;
    totalLabel: string;
    onRemoveLine?: (line: PayslipLine) => void;
    removing?: number | null;
    className?: string;
}) {
    return (
        <section className={cn('flex flex-col', className)}>
            <h3 className="border-b border-border bg-muted/40 px-4 py-2 text-sm font-semibold sm:px-5">
                {title}
            </h3>
            <ul className="flex-1 divide-y divide-border/60">
                {lines.length === 0 && (
                    <li className="px-4 py-3 text-sm text-muted-foreground sm:px-5">
                        None
                    </li>
                )}
                {lines.map((line) => {
                    const reduction = line.amount < 0;

                    return (
                        <li
                            key={line.id}
                            className={cn(
                                'group flex items-start gap-3 px-4 py-2 sm:px-5',
                                reduction && 'pl-7 sm:pl-8',
                            )}
                        >
                            <div className="min-w-0 flex-1">
                                <p
                                    className={cn(
                                        'text-sm',
                                        reduction && 'text-muted-foreground',
                                    )}
                                >
                                    {line.label}
                                    {line.is_manual && (
                                        <span className="ml-1.5 rounded border border-border px-1 text-[10px] font-medium text-muted-foreground">
                                            Adjustment
                                        </span>
                                    )}
                                </p>
                                {line.quantity !== null && (
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        {quantity(
                                            Math.abs(line.quantity),
                                            line.unit,
                                        )}
                                        {line.rate !== null &&
                                            ` × ${amount(line.rate)}`}
                                    </p>
                                )}
                            </div>
                            <span
                                className={cn(
                                    'pt-px text-sm tabular-nums',
                                    reduction
                                        ? 'text-rose-600 dark:text-rose-400'
                                        : 'font-medium',
                                )}
                            >
                                {reduction ? '−' : ''}
                                {amount(Math.abs(line.amount))}
                            </span>
                            {onRemoveLine && line.is_manual && (
                                <button
                                    type="button"
                                    onClick={() => onRemoveLine(line)}
                                    disabled={removing === line.id}
                                    aria-label={`Remove ${line.label}`}
                                    className="-mr-1 rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-40"
                                >
                                    <X className="size-3.5" />
                                </button>
                            )}
                        </li>
                    );
                })}
            </ul>
            <div className="flex items-center justify-between border-t border-border px-4 py-2.5 sm:px-5">
                <span className="text-sm font-medium">{totalLabel}</span>
                <span className="text-sm font-semibold tabular-nums">
                    {money(total)}
                </span>
            </div>
        </section>
    );
}

/**
 * The days behind the pay — the attendance the payslip was worked out from —
 * as small labelled figures. Only what is non-zero is shown, beyond the days
 * worked.
 */
export function PayslipFacts({ payslip }: { payslip: Payslip }) {
    const f = payslip.figures;
    const facts: { label: string; value: ReactNode }[] = [];
    const push = (label: string, value: number | undefined, show = false) => {
        if (value || show) {
            facts.push({ label, value: value ?? 0 });
        }
    };

    if (f.days_worked !== undefined) {
        push('Days worked', f.days_worked, true);
        push('Paid leave', f.paid_leave_days);
        push('Regular holidays', f.regular_holidays);
        push('Absences', f.absences);
        push('Half days', f.half_days);
        push('Unpaid leave', f.unpaid_leave_days);

        if (f.late_minutes) {
            facts.push({ label: 'Late', value: `${f.late_minutes} min` });
        }

        if (f.undertime_minutes) {
            facts.push({
                label: 'Undertime',
                value: `${f.undertime_minutes} min`,
            });
        }

        if (f.overtime_minutes) {
            facts.push({
                label: 'Overtime',
                value: `${hoursFrom(f.overtime_minutes)} hr`,
            });
        }

        if (f.night_minutes) {
            facts.push({
                label: 'Night hours',
                value: `${hoursFrom(f.night_minutes)} hr`,
            });
        }
    }

    if (f.thirteenth_month) {
        facts.push({
            label: 'Basic pay counted',
            value: money(f.thirteenth_month.basic_earned),
        });

        if (f.thirteenth_month.already_paid > 0) {
            facts.push({
                label: '13th month already paid',
                value: money(f.thirteenth_month.already_paid),
            });
        }
    }

    if (f.annualised_tax) {
        facts.push({
            label: 'Taxable pay for the year',
            value: money(f.annualised_tax.taxable),
        });
        facts.push({
            label: 'Tax due for the year',
            value: money(f.annualised_tax.tax),
        });
        facts.push({
            label: 'Withheld before',
            value: money(f.annualised_tax.withheld),
        });
    }

    if (facts.length === 0) {
        return null;
    }

    return (
        <dl className="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-4">
            {facts.map((fact) => (
                <div key={fact.label} className="min-w-0">
                    <dt className="truncate text-xs text-muted-foreground">
                        {fact.label}
                    </dt>
                    <dd className="text-sm font-medium tabular-nums">
                        {fact.value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** The rates the pay was worked out at, and what the company paid on top. */
export function PayslipRates({ payslip }: { payslip: Payslip }) {
    const c = payslip.contributions;
    const employer = [
        {
            label: 'SSS (with EC)',
            value: (c.sss?.employer ?? 0) + (c.sss?.ec ?? 0),
        },
        { label: 'PhilHealth', value: c.philhealth?.employer ?? 0 },
        { label: 'Pag-IBIG', value: c.pagibig?.employer ?? 0 },
    ].filter((row) => row.value > 0);

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <dl className="space-y-1.5 text-sm">
                <Row
                    label={
                        payslip.pay_basis === 'daily'
                            ? 'Daily rate'
                            : 'Monthly rate'
                    }
                    value={money(payslip.rate)}
                />
                {payslip.pay_basis === 'monthly' && (
                    <Row
                        label="Daily equivalent"
                        value={money(payslip.daily_rate)}
                    />
                )}
                <Row
                    label="Hourly equivalent"
                    value={money(payslip.hourly_rate)}
                />
                <Row label="Taxable pay" value={money(payslip.taxable)} />
            </dl>
            <dl className="space-y-1.5 text-sm">
                {employer.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No employer contributions on this payslip.
                    </p>
                ) : (
                    <>
                        {employer.map((row) => (
                            <Row
                                key={row.label}
                                label={`Employer ${row.label}`}
                                value={money(row.value)}
                            />
                        ))}
                        <Row
                            label="Paid by the company on top"
                            value={money(payslip.employer_cost)}
                            strong
                        />
                    </>
                )}
            </dl>
        </div>
    );
}

function Row({
    label,
    value,
    strong = false,
}: {
    label: string;
    value: string;
    strong?: boolean;
}) {
    return (
        <div className="flex items-baseline justify-between gap-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className={cn('tabular-nums', strong && 'font-semibold')}>
                {value}
            </dd>
        </div>
    );
}

function longDate(date: string): string {
    const [y, m, d] = date.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-US', {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    });
}
