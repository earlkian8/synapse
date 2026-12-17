/**
 * Centralised endpoint map for Payroll (ADR 0118). Mirrors the named routes in
 * routes/payroll.php and the settings routes in routes/setup.php. Runs and
 * payslips are addressed by hashid; lines, items and loans by numeric id.
 */
export const payrollRoutes = {
    index: '/payroll',

    // Runs.
    runs: '/payroll/runs',
    store: '/payroll/runs',
    run: (hashid: string) => `/payroll/runs/${hashid}`,
    recompute: (hashid: string) => `/payroll/runs/${hashid}/recompute`,
    addPeople: (hashid: string) => `/payroll/runs/${hashid}/people`,
    destroy: (hashid: string) => `/payroll/runs/${hashid}`,
    approve: (hashid: string) => `/payroll/runs/${hashid}/approve`,
    reopen: (hashid: string) => `/payroll/runs/${hashid}/reopen`,
    release: (hashid: string) => `/payroll/runs/${hashid}/release`,
    void: (hashid: string) => `/payroll/runs/${hashid}/void`,
    register: (hashid: string, format: 'xlsx' | 'csv' | 'pdf') =>
        `/payroll/runs/${hashid}/register.${format}`,
    bank: (hashid: string) => `/payroll/runs/${hashid}/bank.csv`,
    payslipsZip: (hashid: string) => `/payroll/runs/${hashid}/payslips.zip`,

    // A payslip inside a run.
    payslipPdf: (hashid: string) => `/payroll/payslips/${hashid}/payslip.pdf`,
    payslipRecompute: (hashid: string) =>
        `/payroll/payslips/${hashid}/recompute`,
    payslipDestroy: (hashid: string) => `/payroll/payslips/${hashid}`,
    lineStore: (hashid: string) => `/payroll/payslips/${hashid}/lines`,
    lineDestroy: (id: number) => `/payroll/lines/${id}`,

    // People, and what they are paid every run.
    people: '/payroll/people',
    itemStore: (employeeId: number) => `/payroll/people/${employeeId}/items`,
    item: (id: number) => `/payroll/items/${id}`,
    loanStore: (employeeId: number) => `/payroll/people/${employeeId}/loans`,
    loan: (id: number) => `/payroll/loans/${id}`,

    // What goes to the government.
    remittances: '/payroll/remittances',
    remittanceWorkbook: (month: string) => `/payroll/remittances/${month}.xlsx`,
    remittanceCsv: (month: string, agency: string) =>
        `/payroll/remittances/${month}/${agency}.csv`,

    // Daily time records (ADR 0122).
    timeRecords: '/payroll/time-records',
    timeRecordsExport: (
        format: 'pdf' | 'xlsx',
        params: {
            from: string;
            to: string;
            department?: number | null;
            search?: string;
        },
    ) => `/payroll/time-records/export.${format}?${query(params)}`,
    timeRecord: (
        employeeId: number,
        format: 'pdf' | 'xlsx',
        from: string,
        to: string,
    ) => `/payroll/time-records/${employeeId}.${format}?${query({ from, to })}`,
    runTimeRecords: (hashid: string, format: 'pdf' | 'xlsx') =>
        `/payroll/runs/${hashid}/time-records.${format}`,

    // One's own.
    me: '/payroll/me',
    myPayslip: (hashid: string) => `/payroll/me/${hashid}`,
    myPayslipPdf: (hashid: string) => `/payroll/me/${hashid}/payslip.pdf`,

    // Company Setup → Payroll.
    settings: '/setup/payroll',
    typeStore: '/setup/payroll/items',
    typesStandard: '/setup/payroll/items/standard',
    type: (hashid: string) => `/setup/payroll/items/${hashid}`,

    employee: (id: number) => `/employees/${id}`,
} as const;

/** A query string from the values that are set. */
function query(params: Record<string, string | number | null | undefined>) {
    return new URLSearchParams(
        Object.entries(params)
            .filter(
                ([, value]) =>
                    value !== null && value !== undefined && value !== '',
            )
            .map(([key, value]) => [key, String(value)]),
    ).toString();
}
