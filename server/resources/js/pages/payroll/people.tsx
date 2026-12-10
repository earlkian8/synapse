import { Head, router, usePage } from '@inertiajs/react';
import {
    BadgeAlert,
    HandCoins,
    IdCard,
    Landmark,
    Users,
    WalletMinimal,
} from 'lucide-react';
import { useState } from 'react';
import {
    DataTable,
    EmptyTableRow,
    FilterSelect,
    ListToolbar,
    PageBody,
    PageHeader,
    rowOpens,
    SearchInput,
    StatTiles,
    TableCard,
    TablePagination,
} from '@/components/data-table';
import { PersonAvatar } from '@/components/person-avatar';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { BasisBadge } from '@/features/payroll/components/badges';
import { PayProfileDialog } from '@/features/payroll/components/pay-profile-dialog';
import { PayrollNav } from '@/features/payroll/components/payroll-nav';
import { money } from '@/features/payroll/constants';
import { payrollRoutes } from '@/features/payroll/routes';
import type { PeoplePageProps, PersonPayRow } from '@/features/payroll/types';

/**
 * Payroll → Pay & loans (ADR 0118): everyone on the payroll, their rate, what
 * they get or give every run, their loans, and the gaps in their record that
 * payroll trips on (no salary, no bank account, no government numbers).
 */
export default function PayrollPeople() {
    const {
        people,
        filters,
        stats,
        departments,
        selected,
        types,
        loan_types,
        can,
    } = usePage<PeoplePageProps>().props;
    const [open, setOpen] = useState(selected !== null);

    const visit = (
        params: Record<string, string | number | null | undefined>,
    ) =>
        router.get(
            payrollRoutes.people,
            { ...filters, employee: undefined, ...params },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const openPerson = (id: number) =>
        router.get(
            payrollRoutes.people,
            { ...filters, page: people.meta.current_page, employee: id },
            {
                only: ['selected'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onSuccess: () => setOpen(true),
            },
        );

    const close = (value: boolean) => {
        setOpen(value);

        if (!value) {
            // Refresh the counts the dialog may have changed.
            router.get(
                payrollRoutes.people,
                { ...filters, page: people.meta.current_page },
                {
                    only: ['people', 'stats', 'selected'],
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        }
    };

    const filtered = filters.search !== '' || filters.department !== null;

    return (
        <>
            <Head title="Pay & loans" />

            <PageBody>
                <PageHeader
                    title="Payroll"
                    description="What each person is paid every run besides their salary, and the loans repaid from it."
                    actions={<PayrollNav current="people" />}
                />

                <StatTiles
                    tiles={[
                        {
                            key: 'people',
                            label: 'On the payroll',
                            value: stats.people,
                            icon: Users,
                            accent: 'teal',
                        },
                        {
                            key: 'no_salary',
                            label: 'No salary set',
                            value: stats.no_salary,
                            icon: WalletMinimal,
                            accent: stats.no_salary > 0 ? 'amber' : 'slate',
                            hint:
                                stats.no_salary > 0
                                    ? 'left out of payroll'
                                    : undefined,
                        },
                        {
                            key: 'no_bank',
                            label: 'No bank account',
                            value: stats.no_bank,
                            icon: Landmark,
                            accent: stats.no_bank > 0 ? 'amber' : 'slate',
                        },
                        {
                            key: 'loans',
                            label: 'Loans being repaid',
                            value: stats.active_loans,
                            icon: HandCoins,
                            accent: 'sky',
                        },
                    ]}
                />

                <div className="flex flex-col gap-3">
                    <ListToolbar
                        filtered={filtered}
                        onReset={() =>
                            visit({
                                search: '',
                                department: null,
                                page: undefined,
                            })
                        }
                    >
                        <SearchInput
                            value={filters.search}
                            onSearch={(search) =>
                                visit({ search, page: undefined })
                            }
                            placeholder="Search by name or no.…"
                            label="Search people"
                        />
                        <FilterSelect
                            label="Filter by department"
                            value={
                                filters.department
                                    ? String(filters.department)
                                    : 'all'
                            }
                            onChange={(value) =>
                                visit({
                                    department:
                                        value === 'all' ? null : Number(value),
                                    page: undefined,
                                })
                            }
                            options={[
                                { value: 'all', label: 'All departments' },
                                ...departments.map((d) => ({
                                    value: String(d.id),
                                    label: d.name,
                                })),
                            ]}
                            className="w-48"
                        />
                    </ListToolbar>

                    <TableCard>
                        <DataTable>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Employee</TableHead>
                                    <TableHead>Basis</TableHead>
                                    <TableHead className="text-right">
                                        Rate
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Items
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Loans
                                    </TableHead>
                                    <TableHead>Record</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {people.data.length === 0 && (
                                    <EmptyTableRow
                                        colSpan={6}
                                        icon={Users}
                                        title={
                                            filtered
                                                ? 'Nobody matches'
                                                : 'Nobody on the payroll yet'
                                        }
                                        description={
                                            filtered
                                                ? 'Try adjusting the search or filters.'
                                                : 'Employees who are active, on leave or suspended show up here.'
                                        }
                                    />
                                )}
                                {people.data.map((person) => (
                                    <PersonRow
                                        key={person.id}
                                        person={person}
                                        onOpen={() => openPerson(person.id)}
                                    />
                                ))}
                            </TableBody>
                        </DataTable>
                        {people.meta.last_page > 1 && (
                            <div className="border-t px-4 py-3">
                                <TablePagination
                                    meta={people.meta}
                                    perPage={people.meta.per_page}
                                    onPage={(page) => visit({ page })}
                                    onPerPage={(per_page) =>
                                        visit({ per_page, page: undefined })
                                    }
                                />
                            </div>
                        )}
                    </TableCard>
                </div>
            </PageBody>

            <PayProfileDialog
                profile={selected}
                types={types}
                loanTypes={loan_types}
                open={open && selected !== null}
                canManage={can.manage}
                canEditEmployee={can.edit_employees}
                onOpenChange={close}
            />
        </>
    );
}

function PersonRow({
    person,
    onOpen,
}: {
    person: PersonPayRow;
    onOpen: () => void;
}) {
    return (
        <TableRow {...rowOpens(onOpen)}>
            <TableCell className="max-w-72">
                <div className="flex items-center gap-2.5">
                    <PersonAvatar
                        name={person.name}
                        initials={person.initials}
                        photo={person.photo}
                        className="size-8"
                    />
                    <div className="min-w-0">
                        <p className="truncate font-medium">{person.name}</p>
                        <p className="truncate text-xs text-muted-foreground">
                            {[
                                person.employee_no,
                                person.position,
                                person.department,
                            ]
                                .filter(Boolean)
                                .join(', ')}
                        </p>
                    </div>
                </div>
            </TableCell>
            <TableCell>
                <BasisBadge basis={person.pay_basis} />
            </TableCell>
            <TableCell className="text-right text-sm tabular-nums">
                {person.rate ? (
                    money(person.rate)
                ) : (
                    <span className="text-amber-700 dark:text-amber-300">
                        Not set
                    </span>
                )}
            </TableCell>
            <TableCell className="text-right text-sm tabular-nums">
                {person.items_count || '—'}
            </TableCell>
            <TableCell className="text-right text-sm tabular-nums">
                {person.loans_count || '—'}
            </TableCell>
            <TableCell>
                <div className="flex flex-wrap gap-1.5">
                    {!person.has_bank && (
                        <Gap
                            icon={<Landmark className="size-3" />}
                            label="No bank account"
                        />
                    )}
                    {!person.has_ids && (
                        <Gap
                            icon={<IdCard className="size-3" />}
                            label="Government numbers missing"
                        />
                    )}
                    {person.has_bank && person.has_ids && (
                        <span className="text-xs text-muted-foreground">
                            Complete
                        </span>
                    )}
                </div>
            </TableCell>
        </TableRow>
    );
}

function Gap({ icon, label }: { icon: React.ReactNode; label: string }) {
    return (
        <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-1.5 py-0.5 text-xs text-amber-700 dark:text-amber-300">
            {icon ?? <BadgeAlert className="size-3" />}
            {label}
        </span>
    );
}

PayrollPeople.layout = {
    breadcrumbs: [
        { title: 'Payroll', href: payrollRoutes.runs },
        { title: 'Pay & loans', href: payrollRoutes.people },
    ],
};
