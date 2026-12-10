# Database: payroll tables

The tables behind the [Payroll module](../modules/payroll.md), created by
`2026_12_10_000000_create_payroll_tables` ([ADR 0118](../decisions/0118-payroll-is-worked-out-from-the-time-records.md)).
The same migration adds `employees.pay_basis` and grants the payroll permissions.
All seven tables are tenant-scoped, with a non-null `organization_id` FK
(ADR 0005) that is left out of the columns below. Money is `decimal(12,2)`, or
`decimal(14,2)` for a run's totals. These are new tables: none of the names
removed in [ADR 0019](../decisions/0019-remove-payroll-and-benefits.md) came back.

```
payroll_settings (1 per company)          pay_item_types
                                               │
employees ──┬── employee_pay_items ────────────┘
            ├── employee_loans
            └── payslips ── payslip_lines ──▶ pay_item_types, employee_loans
                   │
payroll_runs ──────┘
```

## `employees.pay_basis`

| Column | Type | Notes |
| --- | --- | --- |
| `pay_basis` | string(8) | `monthly` (default) or `daily`: whether `basic_salary` is a month's pay or a day's. |

## `payroll_settings`

One row per company (`organization_id` is **unique**), written the first time the
settings are saved. Until then the defaults apply. `PayrollRules` is the value built from it, and the
class documents every default.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `pay_frequency` | string(16) | `weekly` / `semi_monthly` (default) / `monthly`. |
| `first_cutoff_day` | tinyint | The day a semi-monthly first period ends (15). |
| `week_ends_on` | tinyint | ISO weekday a weekly period ends on (7 = Sunday). |
| `pay_day_lag` | tinyint | Days from a period's end to its pay date (0). |
| `contribution_timing` | string(8) | `split`: a share each run; `last`: all on the month's last run. |
| `days_per_year` | smallint | The daily-rate factor: 261 (default), 262, 313, 314 or 365. |
| `hours_per_day` | decimal(4,2) | 8. |
| `premiums` | json, nullable | Multiples of the hourly rate: `overtime`, `overtime_special`, `rest_day`, `special_day`, `special_rest_day`, `regular_holiday`, `regular_holiday_rest_day`, `night_differential`. Null means the defaults. |
| `statutory` | json, nullable | `sss` (employee and employer rate, credit range and step, MPF threshold, EC), `philhealth` (rate, floor, ceiling) and `pagibig` (rates, low-earner threshold, maximum compensation). |
| `tax_table` | json, nullable | The annual graduated table: rows of `{over, base, rate}`. |
| `thirteenth_month_exempt` | decimal(12,2) | The tax-free ceiling on 13th month and other benefits (90,000). |
| `convertible_leave` | json, nullable | Leave type codes paid out at final pay, upper case. Null means `["VL","SIL"]`. |
| timestamps | | |

## `pay_item_types`

A company's kinds of allowance and deduction. Soft-deleted, so payslip lines that
name one keep their history.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `name` | string(80) | "Rice subsidy". |
| `code` | string(20) | "RICE". Unique among the company's live kinds, checked by the request. |
| `kind` | string(10) | `earning` / `deduction`. |
| `is_taxable` | boolean | For an earning: does it count toward taxable pay. |
| `description` | string(255), nullable | |
| `is_active` | boolean | An inactive kind cannot be given to anybody new. Items already given go on until they end. |
| timestamps, `deleted_at` | | Indexed with `organization_id`. |

## `employee_pay_items`

What one person is paid or charged every regular run.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `employee_id` | FK → employees | `cascadeOnDelete`. |
| `pay_item_type_id` | FK → pay_item_types | `cascadeOnDelete`. |
| `amount` | decimal(12,2) | Per run. |
| `starts_on`, `ends_on` | date, nullable | In force for a run whose dates overlap them (`inForce` scope). Open-ended when null. |
| `note` | string(255), nullable | |
| `created_by` | FK → users, nullable | `nullOnDelete`. |
| timestamps | | Indexed on `(organization_id, employee_id)`. |

## `employee_loans`

A loan repaid through payroll. What is left is **derived**: the principal less the
loan's lines in **approved and released** runs. It is never stored, so voiding a
run gives a repayment back without bookkeeping.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `employee_id` | FK → employees | `cascadeOnDelete`. Indexed. |
| `type` | string(24) | `sss_salary` / `sss_calamity` / `pagibig_multi_purpose` / `pagibig_calamity` / `company` / `cash_advance`. |
| `reference_no` | string(40), nullable | The agency's loan number. |
| `principal` | decimal(12,2) | What is to be repaid. |
| `amortization` | decimal(12,2) | Taken each run, or what is left if less. |
| `starts_on` | date | No repayment is taken from a run that ends before it. |
| `status` | string(10) | `active` / `paid` / `stopped`. Release marks a loan `paid` when it reaches the principal, and a void makes it `active` again. Indexed with `organization_id`. |
| `note` | string(255), nullable | |
| `created_by` | FK → users, nullable | `nullOnDelete`. |
| timestamps | | |

## `payroll_runs`

One run over a date range. Addressed by **hashid**.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `reference` | string(24) | `PR-2026-0001`; `TM-` for 13th month, `FP-` for final pay; numbered per kind and year. **Unique** per company. |
| `kind` | string(20) | `regular` / `thirteenth_month` / `final_pay`. |
| `period_start`, `period_end` | date | A regular run covers at most 62 days. Indexed on `(organization_id, period_end)`. |
| `pay_date` | date | |
| `status` | string(10) | `draft` → `approved` → `released`, or `void`. Indexed with `organization_id`. |
| `options` | json | What generation was asked for: `contributions`, `contribution_share` (the month's share this run carries), `withhold_tax`, `pay_items`, `loans`, `leave_conversion`, `selection` (`everyone` / `department` / `chosen`) and `department`. |
| `rules` | json | The `PayrollRules` the run is worked out under, **frozen** at generation. A recompute takes the settings as they now stand. |
| `employee_count`, `gross`, `deductions`, `net`, `employer_cost` | int / decimal(14,2) | The sum of the run's payslips, kept by `PayrollEngine::total()`. |
| `notes` | text, nullable | |
| `created_by`, `computed_by`, `approved_by`, `released_by`, `voided_by` | FK → users, nullable | `nullOnDelete`. |
| `computed_at`, `approved_at`, `released_at`, `voided_at` | timestamp, nullable | |
| `void_reason` | text, nullable | Required to void. |
| timestamps | | |

## `payslips`

One person's pay in a run (`unique(payroll_run_id, employee_id)`). Addressed by
**hashid**. Indexed on `(organization_id, employee_id)` for self-service.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `payroll_run_id` | FK → payroll_runs | `cascadeOnDelete`. |
| `employee_id` | FK → employees | `cascadeOnDelete`. |
| `employee` | json | The person as the record said when worked out: name, number, department, position, employment type, TIN, SSS, PhilHealth and Pag-IBIG numbers, bank and account. A payslip reads the same after the record changes. |
| `period_start`, `period_end` | date | Copied from the run. |
| `pay_basis` | string(8) | `monthly` / `daily`, at the time. |
| `rate` | decimal(12,2) | `basic_salary` at the time. |
| `daily_rate`, `hourly_rate` | decimal(12,4) | |
| `attendance` | json, nullable | The figures the pay came from: days worked, paid days, absences, half days, paid and unpaid leave days, holidays, minutes late and undertime, overtime and night minutes by kind of day, and, for a final pay, the annualised tax. |
| `contributions` | json, nullable | Each agency's basis, employee and employer shares (SSS credit, EC and MPF too), and the month's share applied. The remittance lists read this. |
| `gross`, `taxable`, `deductions`, `net`, `employer_cost` | decimal(12,2) | `gross` and `deductions` are the sums of the lines; `net` can be negative only through a hand-added deduction. |
| `warnings` | json, nullable | `[{code, message}]`. The codes are `negative_net`, `short`, `unapproved_overtime`, `incomplete`, `future_days`, `basic_floor`, `estimated`, `partial_year`, `missing_bank` and `missing_ids`. |
| `viewed_at` | timestamp, nullable | The first time the person opened it, on the web or in the app. |
| timestamps | | |

## `payslip_lines`

A payslip line by line. Working a payslip out again replaces every line except
those with `is_manual`.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `payslip_id` | FK → payslips | `cascadeOnDelete`. Indexed. |
| `kind` | string(10) | `earning` / `deduction`. |
| `category` | string(24) | **Earnings:** `basic`, and the negative basic lines `not_employed`, `absence`, `half_day`, `unpaid_leave`, `late`, `undertime` (`PayslipLine::BASIC`, what a 13th month is a twelfth of); then `overtime`, `premium`, `night`, `thirteenth_month`, `leave_conversion`, `allowance`, `tax_refund`. **Deductions:** `sss`, `philhealth`, `pagibig`, `tax`, `deduction`, `loan`. HR's own lines are `adjustment`. |
| `label` | string(120) | As printed. |
| `quantity`, `unit`, `rate` | decimal(10,2) / string(8) / decimal(12,4), nullable | "3 days × 1,149.43", "95 min × 2.39". |
| `amount` | decimal(12,2) | Signed within its kind: a basic deduction such as `absence` is a negative earning. |
| `is_taxable` | boolean | For an earning. |
| `is_manual` | boolean | Added by HR. Kept across a recompute. |
| `pay_item_type_id` | FK → pay_item_types, nullable | `nullOnDelete`. |
| `employee_loan_id` | FK → employee_loans, nullable | `nullOnDelete`. Indexed: a loan's repayments are summed from here. |
| `created_by` | FK → users, nullable | Who added a manual line. |
| `sort` | smallint | The order on the payslip. |
| timestamps | | |
