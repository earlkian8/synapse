import { Head, usePage } from '@inertiajs/react';
import { PageBody, PageHeader } from '@/components/data-table';
import { PayItemTypes } from '@/features/payroll/components/pay-item-types';
import { SettingsForm } from '@/features/payroll/components/settings-form';
import type { SettingsPageProps } from '@/features/payroll/types';

/**
 * Company Setup → Payroll Settings (ADR 0118): the pay schedule, rates,
 * premiums, contribution and tax tables, and the allowances and deductions
 * people can be given.
 */
export default function SetupPayroll() {
    const props = usePage<SettingsPageProps>().props;

    return (
        <>
            <Head title="Payroll Settings" />

            <PageBody className="mx-auto w-full max-w-5xl">
                <PageHeader
                    title="Payroll Settings"
                    description={
                        props.saved
                            ? 'How pay is worked out. A run keeps the settings it was worked out with.'
                            : 'These are the standard Philippine rates for 2025. Check the pay schedule, then save.'
                    }
                />

                <SettingsForm
                    settings={props.settings}
                    defaults={props.defaults}
                    current_period={props.current_period}
                    leave_types={props.leave_types}
                    can={props.can}
                />

                <PayItemTypes
                    types={props.types}
                    canManage={props.can.manage}
                />
            </PageBody>
        </>
    );
}

SetupPayroll.layout = {
    breadcrumbs: [
        { title: 'Company Setup', href: '/setup/departments' },
        { title: 'Payroll Settings', href: '/setup/payroll' },
    ],
};
