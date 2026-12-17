# Payroll

Pay worked out from the daily time records, one **run** at a time. A run is
generated in one click for a date range, checked and adjusted as a draft, approved,
then released to the people it pays, or voided. Philippine contributions (SSS,
PhilHealth, Pag-IBIG) and withholding tax are worked out from tables the company can
edit. The *why* is in [ADR 0118](../decisions/0118-payroll-is-worked-out-from-the-time-records.md),
which supersedes the removal in [ADR 0019](../decisions/0019-remove-payroll-and-benefits.md);
this doc is the *how*. Everything is tenant-scoped (ADR 0005). The tables are in
[Payroll tables](../database/payroll-tables.md).

> Status: **Active** · Route prefix: `/payroll` · Settings: `/setup/payroll`
> Sidebar: Payroll (shown for `payroll.view` or `payroll.view-own`), and
> Company Setup → Payroll Settings (`setup.payroll.view`)

## Sections

The header's sections (`PayrollNav`) are **My payslips ‖ Pay runs · DTR · Pay &
loans · Remittances**. Somebody who may only see their own pay sees *My payslips* alone, and
`/payroll` sends them there. Everyone else lands on *Pay runs*.

## Surfaces

- **`/payroll/runs`**: every run.
  - Four stat tiles: drafts to finish, approved but not released, the last released
    run's net, and gross paid this year.
  - *Open · Released · Void* views and a search over reference and notes. Each row shows the reference, kind, period, pay date, headcount, net and
    status, and opens the run.
  - **Generate payroll** opens the one-click dialog:
    - **Kind:** *Regular payroll*, *13th month* or *Final pay*.
    - **Dates:** the pay schedule's periods as presets, or custom dates, and the
      pay date (the schedule's pay day by default).
    - **Who:** everyone, one department, or people chosen. Final pay picks one
      leaver from Offboarding, with their last working day.
    - **Switches:** contributions, withholding tax, recurring items, loans, and
      unused leave converted to cash (final pay only).
    - **Notes.**

    The toast says who was left out and why: already paid for those dates, no
    salary, or nothing due.
- **`/payroll/runs/{run}`**: the run.
  - A lifecycle stepper (*Generated → Approved → Released*, with who and when), and
    the figures: gross, deductions, net and the company's share.
  - A **composition bar** of where gross pay goes: take-home pay, SSS / PhilHealth /
    Pag-IBIG, withholding tax, loans and other deductions. It has a legend with
    amounts.
  - **Checks**: every coded warning across the payslips, at three levels. *Blocks
    approval* is a negative net. *Worth checking* covers unapproved overtime,
    missing clock-outs, days not yet worked, the basic-pay floor, an estimated
    13th month, and a history that starts mid-year. *For information* covers no
    bank account and missing government numbers. Each one expands to the people it
    names, with the message, and a name opens that payslip.
  - The **register**: one row per person with basic, overtime and premiums,
    allowances, gross, each contribution, tax, loans, other deductions and net.
    It has search, sorting and a *Needs a look* toggle for flagged payslips. A row opens the **payslip dialog** (`?payslip=`),
    which has the full ledger, the facts it was worked out from (days, absences,
    minutes late, overtime) and the rates. In a draft the dialog adds an adjustment
    (earning or deduction, taxable or not), removes a hand-added line, recomputes
    the person, or takes them out of the run. Previous and next move through the
    register, and *PDF* downloads the payslip.
  - **Actions by status:**
    - *Draft:* recompute all, add people, approve, delete.
    - *Approved:* reopen, release, void.
    - *Released:* void (with a reason).
  - **Export:** *Excel workbook*, *PDF, for signing*, *CSV*, *Bank file*, and
    *Every payslip as PDF* (one ZIP, a PDF per person). A regular or final-pay run
    adds **Daily time records**, as PDF or Excel, for the people it pays over its
    dates. The payslip dialog has a **DTR** button for that person's record.
- **`/payroll/time-records`**: *DTR*, the daily time record
  ([ADR 0122](../decisions/0122-a-dtr-is-printed-from-the-days-payroll-pays.md)).
  - **Period:** the current and previous pay periods, this month and last month as
    presets, or any dates up to 62 days. With no dates it opens on the current pay
    period.
  - Stat tiles count people with a record, late arrivals, days without a clock-out
    and overtime awaiting approval.
  - Search and a department filter lead to a table of everyone employed in the
    period. Each row has a mark for each day (present, late, absent, leave, rest
    day, holiday), the days present, worked hours, late, undertime and overtime,
    and PDF and Excel links.
  - A row (`?employee=`) opens the **DTR dialog**: the person's regular hours and
    totals, then a line per day with the morning arrival and departure, the
    afternoon arrival and departure, worked, late, undertime and overtime, the
    remarks, and a strip that draws the sessions worked over the shift. Previous
    and next move through the table, and the footer downloads Excel or *PDF, for
    signing*.
  - **Download all** gives everyone in the table (search and department applied)
    as one PDF, a page per person, or one workbook, a summary sheet and a sheet per
    person. It is limited to 150 people a file.

  How a day is laid out: the punches are paired into sessions. The split point is
  the middle of the shift's lunch gap (the middle of the shift when it has none,
  noon on a day without a shift). The gap nearest it is lunch: the session before
  it gives the morning arrival and departure, the session after it the afternoon.
  A single session across the split is a morning arrival and an afternoon
  departure, and a day worked only in the morning or only in the afternoon fills
  that half. Any other gap is listed in the remarks as a break. Worked, late,
  undertime and overtime are the attendance record's own figures, the same ones
  payroll pays, and a time after midnight is marked *+1*. Today, clocked in and
  not out yet, reads *Still clocked in* and is not counted as a day without a
  clock-out.

  The **PDF** is portrait A4 under the letterhead, one page per person, with the
  totals, the certification, and lines for the employee and the company signatory
  (Civil Service Form 48 is its model). The **workbook** keeps times and durations
  as real Excel values (`h:mm AM/PM`, `[h]:mm`), so they can be summed.
- **`/payroll/people`**: *Pay & loans*. Stat tiles count people on the payroll, people
  with no salary set, people with no bank account, and loans being repaid. Search
  and a department filter lead to a table of each person's basis, rate, how many
  standing items and loans they have, and what their record lacks (no bank account,
  government numbers missing). A row
  (`?employee=`) opens their **pay profile**: standing allowances and deductions,
  each with an amount and optional start and end dates, and loans (SSS, Pag-IBIG,
  company), each with a principal, amortization, start date, the balance repaid
  and status (active, paid, stopped).
- **`/payroll/remittances`**: a month's government remittances from the runs
  **released** in it. It has tabs for **SSS** (credit, employee, employer, EC, of
  which MPF), **PhilHealth**, **Pag-IBIG** and **BIR 1601-C** (gross, non-taxable,
  taxable, tax withheld). Each tab has a per-person table with totals and its own
  CSV. *Whole month as Excel* gives all four in one workbook.
- **`/payroll/me`** (`payroll.view-own`): *My payslips*. Tiles show gross pay,
  take-home pay and tax withheld this year. The table lists released payslips, with
  a dot on ones not yet opened. **`/payroll/me/{payslip}`** shows the ledger and
  downloads the PDF, and opening it stamps `viewed_at`.
- **`/setup/payroll`**: *Payroll Settings*.
  - **Pay schedule:** weekly, twice a month (the first cutoff day) or monthly, the
    day a week ends, and the days from cutoff to pay day.
  - **Contribution timing:** split across the month's runs, or all on the last.
  - **Rate factors:** days per year and hours per day.
  - **Premiums** in percent.
  - The **SSS, PhilHealth and Pag-IBIG** tables and the **tax table**.
  - **13th month:** the tax-free ceiling, and the **leave paid out at final pay**,
    ticked from the company's paid leave types by code.
  - **Kinds of allowance and deduction** (`pay_item_types`): name, code, earning or
    deduction, taxable, active. The standard kinds can be added in one go: the de minimis
    allowances (rice, clothing, laundry, medical cash), transportation,
    communication and meal allowances, and canteen, uniform and co-op deductions.

  A sticky bar saves the settings form.
- **Employees**: the form's *Compensation* section has **Paid by** (*the month* or
  *the day*), and the salary label and hint follow it. The detail dialog reads
  *Daily rate* for a daily-rated person.

## How a payslip is worked out

`App\Support\Payroll\PayrollCalculator` holds the arithmetic. It is pure apart from
the rules it is given, and has its own test file.

1. **Rates.** A monthly-rated daily rate is salary × 12 ÷ days per year (261 by
   default), and a daily-rated monthly equivalent is rate × days per year ÷ 12. The
   hourly rate is the daily rate ÷ hours per day.
2. **Basic pay** comes from the attendance cells (`AttendanceRangeQuery`, the
   attendance screens' own day matrix).
   - **Monthly-rated:** salary ÷ runs in a month, less each absence, half day and
     unpaid leave day at the daily rate, and less the working days before hire or
     after the last working day.
   - **Daily-rated:** each day worked, paid leave day and regular holiday on a
     working day.
   - **Both:** lateness and undertime come off by the minute. Final pay pays
     everyone by the day.
   - Basic pay never goes below zero (warning `basic_floor`).
3. **On top.** Holiday work on a scheduled working day earns only what the holiday
   adds (+30%, +100%). Rest-day work earns the whole premium (130%, 150%, 260%).
   Approved overtime pays 125% on an ordinary day, otherwise the day's rate × 130%.
   Overtime waiting for sign-off is not paid (`unapproved_overtime`). Night minutes
   earn 10%. Days still to come are paid as scheduled (`future_days`), and a day
   without a clock-out is flagged (`incomplete`).
4. **13th month and final pay** (non-regular runs). The 13th month is a twelfth of
   basic pay in the year's released regular and final runs, less what was already
   paid. It is tax-free up to the ceiling, and the excess is a separate taxable line.
   With no released history it is estimated (`estimated`), and a history starting
   more than a month into the year is flagged (`partial_year`). Final pay adds the
   pro-rated 13th month and unused leave of the configured codes at the daily rate.
5. **Standing earnings** (regular runs only) and hand-added earnings.
6. **Contributions** on the monthly basic (`Statutory`), times the run's share of the
   month (`PayrollPeriods::contributionShare`). They are taken only as far as net
   allows (`short`), and the employer shares go to `employer_cost`.
7. **Tax.** On a regular run: annualTax(taxable × runs a year) ÷ runs a year. On
   final pay the year is settled: tax on year-to-date taxable plus this run, less
   year-to-date withheld. A negative result is a `tax_refund` earning.
8. **Hand-added deductions**, then **standing deductions** and **loans**, only as far
   as net allows (`short`). Final pay takes each loan's whole balance.
9. **Finish.** It warns on a missing bank account (`missing_bank`), missing
   government numbers (`missing_ids`) and a negative net (`negative_net`, which
   blocks approval).

## Backend

- **`PayrollWorkflow`** is every step: `generate`, `recompute`, `addPeople`,
  `removePayslip`, `addAdjustment`, `removeAdjustment`, `approve`, `reopen`,
  `release`, `void` and `delete`. It enforces the lifecycle and writes the activity
  log (`logName: 'payroll'`, by reference and headcount, never amounts). It sends
  notifications to approvers when a run is approved, to each person when it is
  released, and to people whose released payslip was voided. A refusal is a
  `PayrollException`, and its message is the toast.
- **`PayrollEngine`** gathers what a payslip needs: attendance cells, standing items
  in force, loans with their balances, Offboarding's last working days, year-to-date
  basic, 13th-month and tax figures, and the lines HR added. It runs the calculator
  and writes the payslip and its lines, keeping hand-added lines across a recompute.
  The run's totals are always the sum of its payslips.
- **`PayrollRoster`**: who is employed between two dates, who is payable, who is
  already paid for any of the dates (the double-pay guard), and the leavers for
  final pay.
- **`PayrollRules`** (the frozen value, defaults documented in the class),
  **`PayrollPeriods`** (current and previous period, pay date, contribution share),
  **`Statutory`** (SSS, PhilHealth, Pag-IBIG, the tax table), **`Money`** (rounding
  and summing to centavos), **`PaySetup`** (settings, standard item kinds, profiles).
- **`PayrollRegister`** builds the register's rows, columns and totals.
  **`PayrollSpreadsheets`** writes the register, bank and remittance files.
  **`PayrollDocuments`** renders the payslip PDF, the run's ZIP and the landscape
  register PDF under the company letterhead (`DocumentRenderer`).
  `PayrollDocuments::timeRecords` renders the DTR PDF
  (`resources/views/documents/time-record.blade.php`), and
  `PayrollSpreadsheets::timeRecordsXlsx` the DTR workbook.
  **`TimeRecords`** builds the DTR cards that the screen, the dialog, the PDF and
  the workbook all read: the people employed in a period, and for each one the days
  (times, sessions, shift, figures, remarks) and totals. Its splitting of a day is
  pure and has its own test file.
  **`PayslipPresenter`** is one payslip, the same for web, PDF and the app.
  **`Remittances`** is a month's agency lists from released runs.
- Controllers in `app/Http/Controllers/Payroll/` (`PayrollController`,
  `PayrollRunController`, `PayslipController`, `PayProfileController`,
  `RemittanceController`, `MyPayslipController`, `TimeRecordController`),
  `Setup\PayrollSettingsController`,
  `Api\PayslipController`, and `Public\SignedPayslipController` (the app's signed
  PDF link). All are thin. FormRequests are in `app/Http/Requests/Payroll/`, and
  every id is confined to the workspace. Screens are built by `App\Queries\PayrollScreens`.
- `routes/payroll.php` declares literal segments before wildcards. Runs and payslips
  are addressed by **hashid**. Generation and recompute are throttled, as is the
  ZIP. The DTR downloads are `time-records/export.{pdf|xlsx}`,
  `time-records/{employee}.{pdf|xlsx}` and `runs/{run}/time-records.{pdf|xlsx}`,
  all throttled and validated by `TimeRecordsRequest`.

## The app

The **Payslips** service (group *Work*, shown when `can_see_payslips`) lists
released payslips and opens one. `GET /api/payslips` and `/api/payslips/{payslip}`
serve them, and `POST /api/payslips/{payslip}/pdf-link` returns a short-lived
signed URL (`api.documents.payslip`) that the app opens in the browser. Files:
`mobile/features/payroll/`, `mobile/app/payslips/`.

## Permissions

| Permission | Grants |
|---|---|
| `payroll.view` | Runs, registers, payslips, *DTR*, *Pay & loans*, remittances, exports |
| `payroll.manage` | Generate, recompute, adjust drafts, add and remove people; pay items and loans |
| `payroll.approve` | Approve, reopen, release, void |
| `payroll.view-own` | One's own released payslips, web and app |
| `setup.payroll.view` / `.manage` | The settings and the kinds of allowance and deduction |

Built-in **HR Manager** gets all six. **Department Head** and **Staff** get
`payroll.view-own`, and Super Admin and Administrator get them all through the
all-permissions grant.

## Seeding

`PayrollSeeder` runs after `OffboardingSeeder`. It saves the default settings and
adds the standard item kinds. It gives about 70% of people a rice allowance, 25% a
transportation allowance, 15% a co-op deduction and 8% a loan. It then generates the
previous pay period and approves and releases it, and generates the latest period as
a draft, so the demo has released payslips and a draft to work on.

## Out of scope

- **The assistant does not read payroll** (ADR 0118).
- **A person's own DTR.** `payroll.view-own` does not open the DTR; people see their
  days under Attendance.
- Year-end annualisation for people who stay, BIR 2316, the minimum-wage earner's
  exemption, de minimis ceilings, and benefits. See
  [not-yet-built](../not-yet-built.md).
