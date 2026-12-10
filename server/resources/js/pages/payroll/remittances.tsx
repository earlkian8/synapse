import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download, FileSpreadsheet, Landmark } from 'lucide-react';
import { useState } from 'react';
import {
    DataTable,
    EmptyTableRow,
    FilterSelect,
    PageBody,
    PageHeader,
    TableCard,
} from '@/components/data-table';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { PayrollNav } from '@/features/payroll/components/payroll-nav';
import { amount, money } from '@/features/payroll/constants';
import { payrollRoutes } from '@/features/payroll/routes';
import type {
    Agency,
    RemittanceRow,
    RemittancesPageProps,
} from '@/features/payroll/types';
import { cn } from '@/lib/utils';

type Column = { key: keyof RemittanceRow; label: string; money?: boolean };

const AGENCIES: {
    key: Agency;
    label: string;
    title: string;
    number: string;
    total: string;
    columns: Column[];
}[] = [
    {
        key: 'sss',
        label: 'SSS',
        title: 'SSS contributions',
        number: 'SSS no.',
        total: 'total',
        columns: [
            { key: 'credit', label: 'Salary credit', money: true },
            { key: 'employee_share', label: 'Employee', money: true },
            { key: 'employer_share', label: 'Employer', money: true },
            { key: 'ec', label: 'EC', money: true },
            { key: 'mpf', label: 'Of which MPF', money: true },
            { key: 'total', label: 'Total', money: true },
        ],
    },
    {
        key: 'philhealth',
        label: 'PhilHealth',
        title: 'PhilHealth premiums',
        number: 'PhilHealth no.',
        total: 'total',
        columns: [
            { key: 'basis', label: 'Basic salary', money: true },
            { key: 'employee_share', label: 'Employee', money: true },
            { key: 'employer_share', label: 'Employer', money: true },
            { key: 'total', label: 'Total', money: true },
        ],
    },
    {
        key: 'pagibig',
        label: 'Pag-IBIG',
        title: 'Pag-IBIG contributions',
        number: 'Pag-IBIG MID no.',
        total: 'total',
        columns: [
            { key: 'basis', label: 'Compensation', money: true },
            { key: 'employee_share', label: 'Employee', money: true },
            { key: 'employer_share', label: 'Employer', money: true },
            { key: 'total', label: 'Total', money: true },
        ],
    },
    {
        key: 'tax',
        label: 'BIR 1601-C',
        title: 'Tax withheld on compensation',
        number: 'TIN',
        total: 'tax',
        columns: [
            { key: 'gross', label: 'Gross pay', money: true },
            { key: 'non_taxable', label: 'Non-taxable', money: true },
            { key: 'taxable', label: 'Taxable', money: true },
            { key: 'tax', label: 'Tax withheld', money: true },
        ],
    },
];

/**
 * Payroll → Remittances (ADR 0118): what is owed to SSS, PhilHealth, Pag-IBIG
 * and the BIR for a month, from the runs released for it — each as the list
 * the agency wants, and the whole month as one workbook.
 */
export default function PayrollRemittances() {
    const { month, month_label, months, remittances } =
        usePage<RemittancesPageProps>().props;
    const [agency, setAgency] = useState<Agency>('sss');
    const current = AGENCIES.find((a) => a.key === agency)!;
    const block = remittances[agency];
    const none = remittances.runs.length === 0;

    const options = months.some((m) => m.value === month)
        ? months
        : [{ value: month, label: month_label }, ...months];

    return (
        <>
            <Head title={`Remittances, ${month_label}`} />

            <PageBody>
                <PageHeader
                    title="Payroll"
                    description="What is owed to the government for a month, from the payroll released for it."
                    actions={<PayrollNav current="remittances" />}
                />

                <div className="flex flex-col gap-3 rounded-xl border border-sidebar-border/70 bg-card px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-sidebar-border">
                    <div className="flex flex-wrap items-center gap-3">
                        <FilterSelect
                            label="Month"
                            value={month}
                            onChange={(value) =>
                                router.get(
                                    payrollRoutes.remittances,
                                    { month: value },
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                        replace: true,
                                    },
                                )
                            }
                            options={options}
                            className="w-44"
                        />
                        <p className="text-sm text-muted-foreground">
                            {none ? (
                                'No payroll released for this month.'
                            ) : (
                                <>
                                    From{' '}
                                    {remittances.runs.map((run, i) => (
                                        <span key={run.hashid}>
                                            {i > 0 && ', '}
                                            <Link
                                                href={payrollRoutes.run(
                                                    run.hashid,
                                                )}
                                                className="font-medium text-foreground underline-offset-2 hover:underline"
                                            >
                                                {run.reference}
                                            </Link>
                                        </span>
                                    ))}
                                </>
                            )}
                        </p>
                    </div>
                    {!none && (
                        <Button size="sm" variant="outline" asChild>
                            <a href={payrollRoutes.remittanceWorkbook(month)}>
                                <FileSpreadsheet className="size-4" />
                                Whole month as Excel
                            </a>
                        </Button>
                    )}
                </div>

                <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                    {AGENCIES.map((a) => {
                        const total = remittances[a.key].totals[a.total] ?? 0;
                        const active = a.key === agency;

                        return (
                            <button
                                key={a.key}
                                type="button"
                                onClick={() => setAgency(a.key)}
                                aria-pressed={active}
                                className={cn(
                                    'rounded-xl border bg-card px-3.5 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    active
                                        ? 'border-[#0ABFBF] ring-1 ring-[#0ABFBF]/40'
                                        : 'border-sidebar-border/70 hover:bg-muted/40 dark:border-sidebar-border',
                                )}
                            >
                                <p className="text-xs font-medium text-muted-foreground">
                                    {a.label}
                                </p>
                                <p className="text-lg leading-tight font-semibold tracking-tight">
                                    {money(total)}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {remittances[a.key].rows.length}{' '}
                                    {remittances[a.key].rows.length === 1
                                        ? 'person'
                                        : 'people'}
                                </p>
                            </button>
                        );
                    })}
                </div>

                <TableCard
                    title={current.title}
                    count={block.rows.length}
                    description={month_label}
                    actions={
                        block.rows.length > 0 && (
                            <Button size="sm" variant="outline" asChild>
                                <a
                                    href={payrollRoutes.remittanceCsv(
                                        month,
                                        agency,
                                    )}
                                >
                                    <Download className="size-4" />
                                    CSV
                                </a>
                            </Button>
                        )
                    }
                >
                    <DataTable>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Employee</TableHead>
                                <TableHead>{current.number}</TableHead>
                                {current.columns.map((c) => (
                                    <TableHead
                                        key={c.key}
                                        className="text-right"
                                    >
                                        {c.label}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {block.rows.length === 0 && (
                                <EmptyTableRow
                                    colSpan={current.columns.length + 2}
                                    icon={Landmark}
                                    title={
                                        none
                                            ? 'Nothing released for this month'
                                            : `No ${current.label} for this month`
                                    }
                                    description={
                                        none
                                            ? 'Remittances are worked out from payroll runs once they are released.'
                                            : undefined
                                    }
                                />
                            )}
                            {block.rows.map((row, i) => (
                                <TableRow key={`${row.employee_no}-${i}`}>
                                    <TableCell>
                                        <p className="font-medium">
                                            {row.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {row.employee_no}
                                        </p>
                                    </TableCell>
                                    <TableCell className="text-sm tabular-nums">
                                        {row.number || (
                                            <span className="text-amber-700 dark:text-amber-300">
                                                Missing
                                            </span>
                                        )}
                                    </TableCell>
                                    {current.columns.map((c) => (
                                        <TableCell
                                            key={c.key}
                                            className={cn(
                                                'text-right text-sm tabular-nums',
                                                c.key === current.total &&
                                                    'font-semibold',
                                            )}
                                        >
                                            {amount(Number(row[c.key] ?? 0))}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))}
                        </TableBody>
                        {block.rows.length > 0 && (
                            <TableFooter>
                                <TableRow>
                                    <TableCell
                                        colSpan={2}
                                        className="font-semibold"
                                    >
                                        Total
                                    </TableCell>
                                    {current.columns.map((c) => (
                                        <TableCell
                                            key={c.key}
                                            className="text-right font-semibold tabular-nums"
                                        >
                                            {block.totals[c.key] === undefined
                                                ? ''
                                                : amount(block.totals[c.key])}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            </TableFooter>
                        )}
                    </DataTable>
                </TableCard>
            </PageBody>
        </>
    );
}

PayrollRemittances.layout = {
    breadcrumbs: [
        { title: 'Payroll', href: payrollRoutes.runs },
        { title: 'Remittances', href: payrollRoutes.remittances },
    ],
};
