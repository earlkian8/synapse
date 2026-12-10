import type { LoanStatus, RunKind, RunStatus } from './types';

export const STATUS_LABELS: Record<RunStatus, string> = {
    draft: 'Draft',
    approved: 'Approved',
    released: 'Released',
    void: 'Void',
};

export const STATUS_TONES: Record<RunStatus, string> = {
    draft: 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
    approved: 'border-sky-500/30 bg-sky-500/10 text-sky-700 dark:text-sky-300',
    released:
        'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    void: 'border-border bg-muted text-muted-foreground line-through decoration-1',
};

/** One sentence on what each state means — under the badge on the run. */
export const STATUS_HINTS: Record<RunStatus, string> = {
    draft: 'Being worked on. Recompute, adjust and check it, then approve it.',
    approved:
        'Locked. Release it to pay people and publish their payslips, or reopen it.',
    released: 'Paid. Payslips are published and loans are counted.',
    void: 'Cancelled. Nothing in it counts.',
};

export const KIND_LABELS: Record<RunKind, string> = {
    regular: 'Regular payroll',
    thirteenth_month: '13th month',
    final_pay: 'Final pay',
};

export const LOAN_STATUS_LABELS: Record<LoanStatus, string> = {
    active: 'Paying',
    paid: 'Paid off',
    stopped: 'Stopped',
};

export const LOAN_STATUS_TONES: Record<LoanStatus, string> = {
    active: 'border-sky-500/30 bg-sky-500/10 text-sky-700 dark:text-sky-300',
    paid: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    stopped: 'border-border bg-muted text-muted-foreground',
};

/**
 * What each payslip warning is called in the run's checklist, and how much it
 * matters: `block` stops approval, `check` wants a look, `info` is a gap in
 * the employee record.
 */
export const WARNINGS: Record<
    string,
    { label: string; level: 'block' | 'check' | 'info' }
> = {
    negative_net: { label: 'Net pay below zero', level: 'block' },
    short: { label: 'Contributions not fully withheld', level: 'check' },
    unapproved_overtime: { label: 'Overtime not approved', level: 'check' },
    incomplete: { label: 'Days without a clock-out', level: 'check' },
    future_days: { label: 'Days not yet worked', level: 'check' },
    basic_floor: { label: 'Deductions capped at basic pay', level: 'check' },
    estimated: { label: '13th month estimated', level: 'check' },
    partial_year: { label: 'Payroll history starts mid-year', level: 'check' },
    missing_bank: { label: 'No bank account', level: 'info' },
    missing_ids: { label: 'Government numbers missing', level: 'info' },
};

export function warningLabel(code: string): string {
    return WARNINGS[code]?.label ?? code.replaceAll('_', ' ');
}

/** Line categories grouped the way the composition bar and register show them. */
export const DEDUCTION_GROUPS: {
    key: string;
    label: string;
    categories: string[];
}[] = [
    {
        key: 'statutory',
        label: 'SSS, PhilHealth, Pag-IBIG',
        categories: ['sss', 'philhealth', 'pagibig'],
    },
    { key: 'tax', label: 'Withholding tax', categories: ['tax'] },
    { key: 'loans', label: 'Loans', categories: ['loan'] },
    {
        key: 'other',
        label: 'Other deductions',
        categories: ['deduction', 'adjustment'],
    },
];

export const EARNING_LABELS: Record<string, string> = {
    basic: 'Basic pay',
    overtime: 'Overtime',
    premium: 'Holiday & rest-day premiums',
    night: 'Night differential',
    allowance: 'Allowances',
    thirteenth_month: '13th month',
    leave_conversion: 'Leave conversion',
    tax_refund: 'Tax refund',
    adjustment: 'Adjustments',
};

/** Basic-pay reductions, shown as negatives under basic pay. */
export const BASIC_CATEGORIES = [
    'basic',
    'not_employed',
    'absence',
    'half_day',
    'unpaid_leave',
    'late',
    'undertime',
];

const peso = new Intl.NumberFormat('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** ₱1,234.50; a negative with a true minus sign. */
export function money(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return '—';
    }

    const amount = Math.abs(value) < 0.005 ? 0 : value;

    return `${amount < 0 ? '−' : ''}₱${peso.format(Math.abs(amount))}`;
}

/** The figure without the sign, for columns whose heading says the currency. */
export function amount(value: number): string {
    return peso.format(Math.abs(value) < 0.005 ? 0 : value);
}

/** ₱1.2M / ₱845K — for tiles, where a headline reads better rounded. */
export function compactMoney(value: number): string {
    return `₱${new Intl.NumberFormat('en-PH', {
        notation: 'compact',
        maximumFractionDigits: value >= 1_000_000 ? 2 : 1,
    }).format(value)}`;
}

export function calendarDate(date: string | null | undefined): string {
    if (!date) {
        return '—';
    }

    const [y, m, d] = date.slice(0, 10).split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

export function dateTime(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

/** A quantity on a line: "3 days", "1.5 hours". */
export function quantity(value: number | null, unit: string | null): string {
    if (value === null) {
        return '';
    }

    const n = Number.isInteger(value)
        ? String(value)
        : value.toFixed(2).replace(/0$/, '');
    const label = unit === 'hours' ? 'hr' : unit === 'days' ? 'day' : unit;

    return label
        ? `${n} ${label}${value === 1 || label === 'hr' ? '' : 's'}`
        : n;
}

export function hoursFrom(minutes: number | undefined): string {
    if (!minutes) {
        return '0';
    }

    const h = minutes / 60;

    return Number.isInteger(h) ? String(h) : h.toFixed(1);
}
