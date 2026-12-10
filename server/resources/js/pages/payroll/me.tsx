import { Head, usePage } from '@inertiajs/react';
import { Landmark, ReceiptText, TrendingUp, Wallet } from 'lucide-react';
import {
    DataTable,
    EmptyTableRow,
    PageBody,
    PageHeader,
    rowOpens,
    StatTiles,
    TableCard,
} from '@/components/data-table';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { RunKindBadge } from '@/features/payroll/components/badges';
import { PayrollNav } from '@/features/payroll/components/payroll-nav';
import { calendarDate, money } from '@/features/payroll/constants';
import { payrollRoutes } from '@/features/payroll/routes';
import type { MePageProps } from '@/features/payroll/types';

/**
 * Payroll → My payslips (ADR 0118): one's own payslips once released, newest
 * first, and the year so far.
 */
export default function MyPayslips() {
    const { payslips, year, has_record } = usePage<MePageProps>().props;

    return (
        <>
            <Head title="My payslips" />

            <PageBody>
                <PageHeader
                    title="My payslips"
                    description="Your pay for each period once it is released, with what was earned and what was taken."
                    actions={<PayrollNav current="me" />}
                />

                {has_record && (
                    <StatTiles
                        tiles={[
                            {
                                key: 'gross',
                                label: `Gross pay in ${year.year}`,
                                value: money(year.gross),
                                icon: TrendingUp,
                                accent: 'teal',
                            },
                            {
                                key: 'net',
                                label: `Take-home pay in ${year.year}`,
                                value: money(year.net),
                                icon: Wallet,
                                accent: 'emerald',
                            },
                            {
                                key: 'tax',
                                label: `Tax withheld in ${year.year}`,
                                value: money(year.tax),
                                icon: Landmark,
                                accent: 'slate',
                            },
                        ]}
                    />
                )}

                <TableCard title="Payslips" count={payslips.length}>
                    <DataTable>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Period</TableHead>
                                <TableHead>Paid on</TableHead>
                                <TableHead className="text-right">
                                    Gross
                                </TableHead>
                                <TableHead className="text-right">
                                    Deductions
                                </TableHead>
                                <TableHead className="text-right">
                                    Net pay
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {payslips.length === 0 && (
                                <EmptyTableRow
                                    colSpan={5}
                                    icon={ReceiptText}
                                    title={
                                        has_record
                                            ? 'No payslips yet'
                                            : 'No employee record'
                                    }
                                    description={
                                        has_record
                                            ? 'Your payslip shows up here, and you are told, once HR releases the payroll.'
                                            : 'Your account is not linked to an employee record, so there are no payslips to show. Ask HR to link it.'
                                    }
                                />
                            )}
                            {payslips.map((slip) => (
                                <TableRow
                                    key={slip.hashid}
                                    {...rowOpens(
                                        payrollRoutes.myPayslip(slip.hashid),
                                    )}
                                >
                                    <TableCell>
                                        <div className="flex items-center gap-2">
                                            {!slip.viewed && (
                                                <span
                                                    className="size-2 shrink-0 rounded-full bg-[#0ABFBF]"
                                                    aria-label="Not opened yet"
                                                />
                                            )}
                                            <span className="font-medium">
                                                {slip.run.period_label}
                                            </span>
                                            <RunKindBadge
                                                kind={slip.run.kind}
                                                label={slip.run.kind_label}
                                            />
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-sm whitespace-nowrap">
                                        {calendarDate(slip.run.pay_date)}
                                    </TableCell>
                                    <TableCell className="text-right text-sm tabular-nums">
                                        {money(slip.gross)}
                                    </TableCell>
                                    <TableCell className="text-right text-sm text-muted-foreground tabular-nums">
                                        {money(slip.deductions)}
                                    </TableCell>
                                    <TableCell className="text-right text-sm font-semibold tabular-nums">
                                        {money(slip.net)}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </DataTable>
                </TableCard>
            </PageBody>
        </>
    );
}

MyPayslips.layout = {
    breadcrumbs: [{ title: 'My payslips', href: payrollRoutes.me }],
};
