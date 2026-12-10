import { cn } from '@/lib/utils';
import {
    LOAN_STATUS_LABELS,
    LOAN_STATUS_TONES,
    STATUS_LABELS,
    STATUS_TONES,
} from '../constants';
import type { LoanStatus, RunKind, RunStatus } from '../types';

const PILL =
    'inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium whitespace-nowrap';

export function RunStatusBadge({ status }: { status: RunStatus }) {
    return (
        <span className={cn(PILL, STATUS_TONES[status])}>
            {STATUS_LABELS[status]}
        </span>
    );
}

/** A run that is not a regular payroll says what it is; a regular one says nothing. */
export function RunKindBadge({
    kind,
    label,
}: {
    kind: RunKind;
    label: string;
}) {
    if (kind === 'regular') {
        return null;
    }

    return (
        <span
            className={cn(
                PILL,
                kind === 'thirteenth_month'
                    ? 'border-violet-500/30 bg-violet-500/10 text-violet-700 dark:text-violet-300'
                    : 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300',
            )}
        >
            {label}
        </span>
    );
}

export function LoanStatusBadge({ status }: { status: LoanStatus }) {
    return (
        <span className={cn(PILL, LOAN_STATUS_TONES[status])}>
            {LOAN_STATUS_LABELS[status]}
        </span>
    );
}

export function BasisBadge({ basis }: { basis: 'monthly' | 'daily' }) {
    return (
        <span className="inline-flex rounded border border-border px-1.5 text-[11px] font-medium text-muted-foreground">
            {basis === 'daily' ? 'Daily' : 'Monthly'}
        </span>
    );
}
