# 0118 — Payroll is worked out from the time records

- **Status:** Accepted
- **Date:** 2026-12-10
- **Supersedes:** [0019 — Remove the Payroll and Benefits modules](./0019-remove-payroll-and-benefits.md)
  (for payroll; benefits stay out)
- **Related:** [0005 — Multi-tenancy](./0005-multi-tenancy.md),
  [0016 — Offboarding and clearance](./0016-offboarding-and-clearance.md),
  [0040 — Punch capture](./0040-punch-capture-geofences-device-ingestion-and-records-for-devices.md),
  [0047 — The table kit](./0047-workforce-list-pages-share-one-table-kit.md),
  [0088 — The app opens its modules from Services](./0088-the-app-opens-its-modules-from-services.md);
  module doc: [Payroll](../modules/payroll.md); tables:
  [Payroll tables](../database/payroll-tables.md).

## Context

ADR 0019 removed an earlier Payroll module as outside an HR product's scope. Since
then the product has grown everything pay depends on: daily time records judged by
attendance policies, approved overtime, the holiday calendar, leave balances, and
Offboarding's last working day. Companies using SYNAPSE still had to copy those
figures into a spreadsheet or a separate payroll system every cutoff, and the
attendance module's *period summary* export existed only to feed that copy.

The earlier module had been a demo: invented statutory figures, no lifecycle beyond
"processed" and "paid", and no exports that a bank or a government agency would
take. Bringing payroll back only makes sense if it is accurate enough to pay people
with.

## Decision

**Payroll returns as a module of its own, worked out from the same day matrix the
attendance screens show** (`AttendanceRangeQuery`). A day cannot be paid one way and
shown another.

### One click, one run

- HR picks a kind (**regular**, **13th month** or **final pay**), a date range and a
  pay date, and who is in it: **everyone** employed on those dates, **one
  department**, or **people chosen** by hand. The dates default to the pay schedule's
  current period. One click writes every payslip as a **draft**.
- **Nobody is paid twice for a day.** Anybody already in a run that covers any of
  the dates, and was not voided, is left out and named. Void that run to pay them
  again.
- People without a salary on their record are left out and counted.

### The lifecycle: Draft → Approved → Released, or Void

- A **draft** can change. It can be recomputed from attendance and settings as they
  now stand, people can be added or taken out, and HR can add adjustment lines by
  hand. Recomputing keeps the hand-added lines.
- **Approve** locks the figures. A run with nobody in it, or with a negative net
  pay, cannot be approved. Approval can be taken back to make a change.
- **Release** shows each payslip to its person, tells them, and closes the loans it
  finished paying.
- **Void** withdraws an approved or released run with a reason. Its loan repayments
  are given back, and people with a released payslip are told. A draft is deleted,
  not voided, and nothing approved is ever edited.
- Approving, releasing and voiding take `payroll.approve`. Generating and changing
  drafts takes `payroll.manage`, so the same person need not do both.

### The rules are frozen into each run

`payroll_settings` holds one company's pay schedule, rate factors, premium rates,
contribution and tax tables, 13th-month ceiling and convertible leave codes. The
defaults are the Philippine rules in force for 2025 and 2026:

- **SSS** (Circular 2024-006): 15% of a ₱5,000 to ₱35,000 salary credit, split 5% to
  the employee and 10% to the employer, with MPF above ₱20,000 and the employer's EC.
- **PhilHealth**: 5% of basic pay between ₱10,000 and ₱100,000, shared equally.
- **Pag-IBIG**: 2% each on up to ₱10,000.
- **Withholding tax**: the TRAIN annual table, applied to the period's taxable pay
  annualised by the number of runs in a year.
- **Premiums** (Labor Code Arts. 87, 93 and 94): overtime 125%, rest day and special
  day 130%, both 150%, regular holiday 200% (260% on a rest day), and night
  differential 10%.

Every value is editable in Company Setup → Payroll, because these tables change by
circular. A run copies the rules it was made under into `payroll_runs.rules`, so a
payslip is always explained by the rules it was made under, even after the settings
change.

### How a payslip is worked out

- **Pay basis per employee.** `employees.pay_basis` says whether `basic_salary` is a
  month or a day. The daily rate is the monthly salary × 12 ÷ the days-per-year
  factor (261 by default), and the hourly rate is the daily rate ÷ 8.
- **Monthly-rated** people are paid the salary ÷ the runs in a month, less absences,
  half days, unpaid leave and lateness and undertime by the minute.
- **Daily-rated** people are paid for each day that pays: days worked, paid leave,
  and a regular holiday on a working day.
- **Premiums follow DOLE's rule.** On a scheduled working day the basic already pays
  the day, so holiday work earns only what the holiday adds. On a rest day the whole
  premium is paid. Only approved overtime is paid. Overtime still waiting for
  sign-off is called out and left unpaid.
- **Contributions** are worked out on the monthly basic, then either split across
  the month's runs or taken on the month's last run (a setting).
- **Deductions come in a fixed order:** contributions, tax, hand-added lines, then
  standing deductions and loans. The last two are taken only as far as the net
  goes, and a shortfall is called out rather than turned into a negative net. Only a
  hand-added deduction can make net pay negative, and that blocks approval.
- **Checks travel with the payslip.** Each problem is a coded warning on the
  payslip, at one of three levels:
  - **Blocks approval:** negative net.
  - **Worth checking:** unapproved overtime, a missing clock-out, days not yet
    worked, the basic-pay floor, a 13th month that was estimated, or a payroll
    history that starts mid-year.
  - **For information:** no bank account, missing government numbers.

  The run screen lists them before anybody approves.

### 13th month and final pay

- The **13th month** run pays a twelfth of the basic pay in the year's *released*
  regular and final-pay runs, less what was already paid. It is tax-free up to
  ₱90,000 (RA 10963). Somebody with no released payroll in the year is estimated
  from their salary and the days they were employed, and flagged. A history that
  starts well into the year is flagged too, since those months were paid outside
  SYNAPSE.
- **Final pay** is for one person, linked to their Offboarding case's last working
  day. It pays the last days by the day and the pro-rated 13th month. It converts
  unused leave of the codes in the settings (VL and SIL by default, Labor Code
  Art. 95) at the daily rate, and settles every open loan.
- **Final pay settles the year's tax**, as BIR asks on separation: the annual tax on
  the year's taxable pay, less what was already withheld. A negative result is
  refunded as an earning.

### What leaves the module

- The **register** of a run, in Excel, CSV and a landscape PDF.
- **Payslip PDFs**, one at a time or a whole run in a ZIP.
- A **bank CSV** of net pay for everyone with a bank account.
- A month's **remittances**: SSS, PhilHealth and Pag-IBIG contribution lists and the
  BIR 1601-C withholding summary, each as CSV, and all together in one workbook.
  They count released runs only.
- Payroll joins the **data export** as its own dataset (`payroll.view`).

### Self-service, on the web and in the app

Everyone with `payroll.view-own` (every built-in role) sees their own released
payslips at `/payroll/me` and in the app's **Payslips** service. The API serves the
same payslips, and the app opens a payslip's PDF through a short-lived signed link,
the way it already opens other documents. Drafts and approved runs are never shown
to the person they pay.

### Kept out on purpose

- **The assistant does not read payroll.** Pay is the most sensitive data in the
  product, and answers about it should come from the payslip, not a summary.
- **The activity log names runs by reference and headcount, never by amount**,
  because people who cannot see pay read it.
- **Benefits stay out**, as ADR 0019 decided.

## Consequences

- Attendance is now load-bearing for pay. A wrong attendance policy pays people
  wrongly. The checks and the draft stage are where that is caught, and
  recomputing a draft picks up corrected time records.
- The statutory tables are data, not code. When a circular changes a rate, a company
  updates it in settings and runs already made keep their own copy.
- `employees.pay_basis` is new, `monthly` by default, so existing salaries keep
  their meaning.
- Year-end annualisation for people who stay (the December true-up), BIR Form 2316,
  the minimum-wage earner's exemption and de minimis ceilings are not built. They
  are listed in [not-yet-built](../not-yet-built.md). Final pay is the only run that
  settles the year.
- ADR 0019 is superseded for payroll. Its removal of benefits still stands.
