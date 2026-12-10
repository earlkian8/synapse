import { Head, usePage } from '@inertiajs/react';
import { FileDown } from 'lucide-react';
import { PageBody, PageHeader } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { RunKindBadge } from '@/features/payroll/components/badges';
import {
    PayslipFacts,
    PayslipLedger,
    PayslipRates,
} from '@/features/payroll/components/payslip-ledger';
import { calendarDate } from '@/features/payroll/constants';
import { payrollRoutes } from '@/features/payroll/routes';
import type { MyPayslipPageProps } from '@/features/payroll/types';

/** One of one's own payslips, whole, with the PDF to keep. */
export default function MyPayslip() {
    const { payslip } = usePage<MyPayslipPageProps>().props;
    const who = payslip.employee;

    return (
        <>
            <Head title={`Payslip, ${payslip.run.period_label}`} />

            <PageBody className="mx-auto w-full max-w-5xl">
                <PageHeader
                    back={{
                        href: payrollRoutes.me,
                        label: 'Back to my payslips',
                    }}
                    title={`Payslip, ${payslip.run.period_label}`}
                    badges={
                        <RunKindBadge
                            kind={payslip.run.kind}
                            label={payslip.run.kind_label}
                        />
                    }
                    description={`${calendarDate(payslip.period_start)} to ${calendarDate(payslip.period_end)}, ${payslip.run.reference}`}
                    actions={
                        <Button size="sm" variant="outline" asChild>
                            <a
                                href={payrollRoutes.myPayslipPdf(
                                    payslip.hashid,
                                )}
                            >
                                <FileDown className="size-4" />
                                Download PDF
                            </a>
                        </Button>
                    }
                />

                <dl className="grid grid-cols-2 gap-x-6 gap-y-3 rounded-xl border border-sidebar-border/70 bg-card px-4 py-3 text-sm sm:grid-cols-4 dark:border-sidebar-border">
                    {[
                        ['Name', who.name],
                        ['Employee no.', who.employee_no],
                        ['Position', who.position],
                        ['Department', who.department],
                        ['TIN', who.tin],
                        ['SSS no.', who.sss_no],
                        ['PhilHealth no.', who.philhealth_no],
                        ['Pag-IBIG no.', who.pagibig_no],
                    ].map(([label, value]) => (
                        <div key={label} className="min-w-0">
                            <dt className="text-xs text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="truncate font-medium">
                                {value || '—'}
                            </dd>
                        </div>
                    ))}
                </dl>

                <PayslipLedger payslip={payslip} />

                <section className="grid gap-4 lg:grid-cols-2">
                    <div className="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border">
                        <h2 className="mb-3 text-sm font-semibold">
                            The days behind it
                        </h2>
                        <PayslipFacts payslip={payslip} />
                    </div>
                    <div className="rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border">
                        <h2 className="mb-3 text-sm font-semibold">
                            Rates and the company’s share
                        </h2>
                        <PayslipRates payslip={payslip} />
                    </div>
                </section>

                <p className="text-xs text-muted-foreground">
                    Something not right? Ask HR. A payslip is corrected by
                    voiding the payroll and running it again, so the one you see
                    is always the one that counts.
                </p>
            </PageBody>
        </>
    );
}

MyPayslip.layout = {
    breadcrumbs: [
        { title: 'My payslips', href: payrollRoutes.me },
        { title: 'Payslip', href: '#' },
    ],
};
