import {
    CalendarClock,
    Landmark,
    ReceiptText,
    UsersRound,
    WalletCards,
} from 'lucide-react';
import { ModuleNav } from '@/components/module-nav';
import { payrollRoutes } from '../routes';

export type PayrollSection =
    'me' | 'runs' | 'time-records' | 'people' | 'remittances';

/**
 * Payroll's sections (ADR 0118): one's own payslips, then what HR runs — the
 * pay runs, the daily time records behind them (ADR 0122), what each person is
 * paid every run (items and loans), and what is owed to the government each
 * month.
 */
export function PayrollNav({ current }: { current: PayrollSection }) {
    return (
        <ModuleNav
            label="Payroll sections"
            current={current}
            groups={[
                [
                    {
                        key: 'me',
                        label: 'My payslips',
                        href: payrollRoutes.me,
                        icon: ReceiptText,
                        permission: 'payroll.view-own',
                    },
                ],
                [
                    {
                        key: 'runs',
                        label: 'Pay runs',
                        href: payrollRoutes.runs,
                        icon: WalletCards,
                        permission: 'payroll.view',
                    },
                    {
                        key: 'time-records',
                        label: 'DTR',
                        href: payrollRoutes.timeRecords,
                        icon: CalendarClock,
                        permission: 'payroll.view',
                    },
                    {
                        key: 'people',
                        label: 'Pay & loans',
                        href: payrollRoutes.people,
                        icon: UsersRound,
                        permission: 'payroll.view',
                    },
                    {
                        key: 'remittances',
                        label: 'Remittances',
                        href: payrollRoutes.remittances,
                        icon: Landmark,
                        permission: 'payroll.view',
                    },
                ],
            ]}
        />
    );
}
