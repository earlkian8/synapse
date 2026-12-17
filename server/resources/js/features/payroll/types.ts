import type { PageMeta } from '@/components/data-table';

/** The shapes the Payroll screens (ADR 0118) are sent — see App\Queries\PayrollScreens. */

export type RunKind = 'regular' | 'thirteenth_month' | 'final_pay';
export type RunStatus = 'draft' | 'approved' | 'released' | 'void';
export type RunView = 'open' | 'released' | 'void';
export type PayBasis = 'monthly' | 'daily';
export type LineKind = 'earning' | 'deduction';

export type Paged<T> = {
    data: T[];
    meta: PageMeta & { per_page: number };
};

export type RunRef = {
    hashid: string;
    reference: string;
    kind: RunKind;
    kind_label: string;
    status: RunStatus;
    period_start: string;
    period_end: string;
    period_label: string;
    pay_date: string;
};

export type RunSummary = RunRef & {
    employee_count: number;
    gross: number;
    deductions: number;
    net: number;
    employer_cost: number;
};

export type RunOptions = {
    contributions?: boolean;
    contribution_share?: number;
    withhold_tax?: boolean;
    pay_items?: boolean;
    loans?: boolean;
    leave_conversion?: boolean;
    selection?: 'everyone' | 'department' | 'chosen';
    department?: string;
};

export type RunDetail = RunSummary & {
    options: RunOptions;
    rules: { frequency: string; days_per_year: number; hours_per_day: number };
    notes: string | null;
    created_by: string | null;
    created_at: string | null;
    computed_at: string | null;
    approved_by: string | null;
    approved_at: string | null;
    released_by: string | null;
    released_at: string | null;
    voided_by: string | null;
    voided_at: string | null;
    void_reason: string | null;
};

export type PayrollCan = {
    view: boolean;
    manage: boolean;
    approve: boolean;
    settings: boolean;
    edit_employees: boolean;
};

export type PeriodPreset = {
    key: 'current' | 'previous';
    label: string;
    start: string;
    end: string;
    pay_date: string;
    contribution_share: number;
};

export type PersonOption = {
    id: number;
    name: string;
    initials: string;
    photo: string | null;
    employee_no: string | null;
    department_id?: number | null;
    department: string | null;
    has_salary?: boolean;
    pay_basis?: PayBasis;
};

export type Leaver = PersonOption & {
    last_working_day: string;
    period_start: string;
    exit_type: string;
    has_salary: boolean;
    has_final_pay: boolean;
};

export type GenerateOptions = {
    frequency: string;
    frequency_label: string;
    periods: PeriodPreset[];
    thirteenth: { start: string; end: string; pay_date: string };
    people: PersonOption[];
    departments: { id: number; name: string }[];
    leavers: Leaver[];
};

export type RunsPageProps = {
    runs: Paged<RunSummary>;
    filters: { view: RunView; search: string };
    counts: Record<RunView, number>;
    stats: {
        drafts: number;
        awaiting_release: number;
        last_net: number | null;
        last_label: string | null;
        year_gross: number;
        year: number;
    };
    generate: GenerateOptions;
    can: PayrollCan;
};

export type PayslipRow = {
    hashid: string;
    employee_id: number;
    name: string;
    employee_no: string | null;
    department: string | null;
    position: string | null;
    initials: string;
    photo: string | null;
    pay_basis: PayBasis;
    days_worked: number | null;
    gross: number;
    deductions: number;
    net: number;
    employer_cost: number;
    warnings: number;
    warning_codes: string[];
    has_bank: boolean;
    viewed: boolean;
};

export type PayslipLine = {
    id: number;
    kind: LineKind;
    category: string;
    label: string;
    quantity: number | null;
    unit: string | null;
    rate: number | null;
    amount: number;
    is_taxable: boolean;
    is_manual: boolean;
};

export type PayslipWarning = { code: string; message: string };

export type Contribution = {
    basis?: number;
    credit?: number;
    employee?: number;
    employer?: number;
    ec?: number;
    mpf_employee?: number;
    mpf_employer?: number;
    share?: number;
};

export type PayslipFigures = Partial<{
    days_worked: number;
    paid_days: number;
    absences: number;
    half_days: number;
    paid_leave_days: number;
    unpaid_leave_days: number;
    regular_holidays: number;
    late_minutes: number;
    undertime_minutes: number;
    overtime_minutes: number;
    unapproved_overtime_minutes: number;
    night_minutes: number;
    rest_day_minutes: number;
    holiday_minutes: number;
    incomplete_days: number;
    future_days: number;
    not_employed_days: number;
    thirteenth_month: {
        basic_earned: number;
        already_paid: number;
        amount: number;
        estimated: boolean;
    };
    annualised_tax: { taxable: number; tax: number; withheld: number };
}>;

export type PayslipEmployee = {
    name?: string;
    employee_no?: string | null;
    department?: string | null;
    position?: string | null;
    tin?: string | null;
    sss_no?: string | null;
    philhealth_no?: string | null;
    pagibig_no?: string | null;
    bank_name?: string | null;
    bank_account_no?: string | null;
};

export type Payslip = {
    hashid: string;
    run: RunRef;
    employee: PayslipEmployee;
    employee_id: number | null;
    period_start: string;
    period_end: string;
    pay_basis: PayBasis;
    rate: number;
    daily_rate: number;
    hourly_rate: number;
    earnings: PayslipLine[];
    deductions: PayslipLine[];
    gross: number;
    taxable: number;
    total_deductions: number;
    net: number;
    employer_cost: number;
    contributions: Partial<
        Record<'sss' | 'philhealth' | 'pagibig', Contribution>
    >;
    figures: PayslipFigures;
    warnings: PayslipWarning[];
    viewed_at: string | null;
};

export type Breakdown = {
    earnings: { category: string; amount: number }[];
    deductions: { category: string; amount: number }[];
};

export type WarningGroup = {
    code: string;
    count: number;
    people: { hashid: string; name: string; message: string }[];
};

export type RunPageProps = {
    run: RunDetail;
    payslips: PayslipRow[];
    breakdown: Breakdown;
    warnings: WarningGroup[];
    selected: Payslip | null;
    addable: {
        id: number;
        name: string;
        employee_no: string | null;
        department: string | null;
    }[];
    can: PayrollCan;
};

export type PayItemKind = 'earning' | 'deduction';

export type PayItemTypeOption = {
    id: number;
    name: string;
    code: string;
    kind: PayItemKind;
    is_taxable: boolean;
};

export type PersonPayRow = {
    id: number;
    name: string;
    initials: string;
    photo: string | null;
    employee_no: string | null;
    department: string | null;
    position: string | null;
    pay_basis: PayBasis;
    rate: number | null;
    items_count: number;
    loans_count: number;
    has_bank: boolean;
    has_ids: boolean;
};

export type PayItem = {
    id: number;
    pay_item_type_id: number;
    name: string | null;
    kind: PayItemKind | null;
    is_taxable: boolean;
    amount: number;
    starts_on: string | null;
    ends_on: string | null;
    note: string | null;
};

export type LoanStatus = 'active' | 'paid' | 'stopped';

export type Loan = {
    id: number;
    type: string;
    label: string;
    reference_no: string | null;
    principal: number;
    amortization: number;
    repaid: number;
    balance: number;
    starts_on: string;
    status: LoanStatus;
    note: string | null;
    has_payments: boolean;
};

export type PayProfile = {
    id: number;
    name: string;
    initials: string;
    photo: string | null;
    employee_no: string | null;
    department: string | null;
    position: string | null;
    pay_basis: PayBasis;
    rate: number | null;
    items: PayItem[];
    loans: Loan[];
};

export type PeoplePageProps = {
    people: Paged<PersonPayRow>;
    filters: { search: string; department: number | null };
    stats: {
        people: number;
        no_salary: number;
        no_bank: number;
        active_loans: number;
    };
    departments: { id: number; name: string }[];
    selected: PayProfile | null;
    types: PayItemTypeOption[];
    loan_types: { value: string; label: string }[];
    can: PayrollCan;
};

export type Agency = 'sss' | 'philhealth' | 'pagibig' | 'tax';

export type RemittanceRow = {
    name: string;
    employee_no: string | null;
    number: string | null;
    credit?: number;
    basis?: number;
    employee_share?: number;
    employer_share?: number;
    ec?: number;
    mpf?: number;
    total?: number;
    gross?: number;
    non_taxable?: number;
    taxable?: number;
    tax?: number;
};

export type RemittanceBlock = {
    rows: RemittanceRow[];
    totals: Record<string, number>;
};

export type RemittancesPageProps = {
    month: string;
    month_label: string;
    months: { value: string; label: string }[];
    remittances: {
        runs: Pick<
            RunRef,
            'hashid' | 'reference' | 'period_label' | 'kind_label'
        >[];
    } & Record<Agency, RemittanceBlock>;
    can: PayrollCan;
};

export type MyPayslipRow = {
    hashid: string;
    run: RunRef;
    gross: number;
    deductions: number;
    net: number;
    viewed: boolean;
};

export type MePageProps = {
    payslips: MyPayslipRow[];
    year: { year: number; gross: number; net: number; tax: number };
    has_record: boolean;
};

export type MyPayslipPageProps = { payslip: Payslip };

export type TaxBracket = { over: number; base: number; rate: number };

export type PayrollSettings = {
    frequency: 'weekly' | 'semi_monthly' | 'monthly';
    first_cutoff_day: number;
    week_ends_on: number;
    pay_day_lag: number;
    contribution_timing: 'split' | 'last';
    days_per_year: number;
    hours_per_day: number;
    premiums: Record<string, number>;
    statutory: Record<'sss' | 'philhealth' | 'pagibig', Record<string, number>>;
    tax_table: TaxBracket[];
    thirteenth_month_exempt: number;
    convertible_leave: string[];
};

export type PayItemTypeRow = {
    id: number;
    hashid: string;
    name: string;
    code: string;
    kind: PayItemKind;
    is_taxable: boolean;
    description: string | null;
    is_active: boolean;
    people: number;
};

export type SettingsPageProps = {
    settings: PayrollSettings;
    defaults: PayrollSettings;
    saved: boolean;
    current_period: { start: string; end: string; pay_date: string };
    types: PayItemTypeRow[];
    leave_types: { code: string; name: string; is_active: boolean }[];
    can: { manage: boolean };
};

// ── Daily time records (ADR 0122) ───────────────────────────────────────────

export type DayStatus =
    | 'present'
    | 'late'
    | 'undertime'
    | 'half_day'
    | 'absent'
    | 'on_leave'
    | 'day_off'
    | 'holiday'
    | 'incomplete';

/** A time in a DTR column: the clock face, and the day it falls on. */
export type DtrTime = {
    /** "08:05", on the day's clock. */
    at: string;
    /** +1 for a time on the next calendar day (a night shift's clock-out). */
    day_offset: number;
    /** Minutes from the work date's midnight. */
    minute: number;
};

export type DtrDay = {
    date: string;
    day: number;
    weekday: string;
    status: DayStatus | null;
    is_future: boolean;
    /** Today, clocked in and not out yet. */
    is_open: boolean;
    times: {
        am_in: DtrTime | null;
        am_out: DtrTime | null;
        pm_in: DtrTime | null;
        pm_out: DtrTime | null;
    };
    /** Stretches on the clock, in minutes from midnight; an open one has no end. */
    sessions: [number, number | null][];
    /** The scheduled shift's segments, in minutes from midnight. */
    shift: [number, number][];
    worked_minutes: number;
    late_minutes: number;
    undertime_minutes: number;
    overtime_minutes: number;
    approved_overtime_minutes: number;
    remarks: string;
    timezone: string | null;
};

export type DtrTotals = {
    days_present: number;
    absences: number;
    leave_days: number;
    rest_days: number;
    holidays: number;
    incomplete_days: number;
    late_days: number;
    worked_minutes: number;
    late_minutes: number;
    undertime_minutes: number;
    overtime_minutes: number;
    approved_overtime_minutes: number;
};

export type DtrPerson = {
    id: number;
    name: string;
    employee_no: string | null;
    department: string | null;
    position: string | null;
    initials: string;
    photo: string | null;
};

export type TimeRecordCard = {
    employee: DtrPerson;
    schedule: string | null;
    timezone: string | null;
    days: DtrDay[];
    totals: DtrTotals;
};

export type TimeRecordRow = {
    employee: DtrPerson;
    schedule: string | null;
    totals: DtrTotals;
    statuses: (DayStatus | null)[];
};

export type TimeRecordPreset = {
    key: 'current' | 'previous' | 'month' | 'last_month';
    label: string;
    from: string;
    to: string;
};

export type TimeRecordsPageProps = {
    period: { from: string; to: string; label: string };
    presets: TimeRecordPreset[];
    people: Paged<TimeRecordRow>;
    stats: {
        people: number;
        late: number;
        incomplete: number;
        unapproved_overtime_minutes: number;
    };
    filters: { search: string; department: number | null };
    departments: { id: number; name: string }[];
    selected: TimeRecordCard | null;
    max_days: number;
    max_people: number;
    can: PayrollCan;
};
