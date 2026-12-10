/** The payslip shapes the API sends (ADR 0118) — see App\Support\Payroll\PayslipPresenter. */

export type RunRef = {
  hashid: string;
  reference: string;
  kind: 'regular' | 'thirteenth_month' | 'final_pay';
  kind_label: string;
  status: 'draft' | 'approved' | 'released' | 'void';
  period_start: string;
  period_end: string;
  period_label: string;
  pay_date: string;
};

export type MyPayslipRow = {
  hashid: string;
  run: RunRef;
  gross: number;
  deductions: number;
  net: number;
  viewed: boolean;
};

export type MyPayslips = {
  payslips: MyPayslipRow[];
  year: { year: number; gross: number; net: number; tax: number };
  has_record: boolean;
};

export type PayslipLine = {
  id: number;
  kind: 'earning' | 'deduction';
  category: string;
  label: string;
  quantity: number | null;
  unit: string | null;
  rate: number | null;
  amount: number;
  is_taxable: boolean;
  is_manual: boolean;
};

export type Payslip = {
  hashid: string;
  run: RunRef;
  employee: {
    name?: string;
    employee_no?: string | null;
    position?: string | null;
    department?: string | null;
  };
  period_start: string;
  period_end: string;
  pay_basis: 'monthly' | 'daily';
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
  figures: Partial<{
    days_worked: number;
    paid_leave_days: number;
    regular_holidays: number;
    absences: number;
    half_days: number;
    unpaid_leave_days: number;
    late_minutes: number;
    undertime_minutes: number;
    overtime_minutes: number;
  }>;
};
