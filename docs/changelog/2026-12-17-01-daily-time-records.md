# Daily time records

Payroll can now produce each person's **daily time record (DTR)**: every day of a
period with the morning arrival and departure, the afternoon arrival and departure,
and the hours worked, late, undertime and overtime. It reads the same attendance
figures payroll pays, so the DTR and the payslip never disagree. It downloads as a PDF
to sign, a page per person, or as an Excel workbook (ADR 0122).

## Highlights

- **Payroll → DTR** (`/payroll/time-records`):
  - The period is the current or previous pay period, this month, last month, or any
    dates up to 62 days.
  - Tiles count people with a record, late arrivals, days without a clock-out and
    overtime awaiting approval.
  - Search and a department filter. Each row shows a mark for every day, the totals,
    and PDF and Excel links.
  - A row opens the **DTR dialog**: the regular hours, the totals, and a line per day
    with the four times, the figures, the remarks and a strip of the sessions worked
    against the shift. Previous and next move through the table.
  - **Download all** gives everyone in the table as one PDF or one workbook, up to 150
    people a file.
- **Pay run → Export → Daily time records**, as PDF or Excel, for the people a regular
  or final-pay run pays, over its dates.
- **Payslip dialog → DTR** downloads that person's record for the run's dates.
- **The PDF** is portrait A4 under the letterhead, a page per person, and fits a
  31-day month. It has the totals, the certification of Civil Service Form 48, and
  lines for the employee and the company signatory.
- **The workbook** has a summary sheet and a sheet per person. Times and durations are
  real Excel values, so they can be summed.

## How a day is laid out

- Punches are paired into sessions. The gap nearest the middle of the shift's lunch
  (the middle of the shift without one, noon without a shift) is lunch: the session
  before it is the morning, the one after it the afternoon.
- One session across that point is a morning arrival and an afternoon departure. A day
  worked only in the morning or only in the afternoon fills that half.
- Other gaps are listed as breaks in the remarks. A time after midnight is marked +1.
- Today, clocked in and not out yet, reads "Still clocked in" and is not counted as
  a day without a clock-out.
- Remarks also name absences, rest days, holidays, leave, half days, a missing
  clock-out, holiday or rest-day work, overtime awaiting approval, a clock-out written
  automatically and a day entered by HR.

## Server

- New:
  - `App\Support\Payroll\TimeRecords`: the DTR cards (person, schedule, days, totals)
    that the screen, dialog, PDF and workbook all read, and the pure splitting of a
    day.
  - `TimeRecordController` and `TimeRecordsRequest` (dates, at most 62 days;
    department confined to the workspace; search).
  - `resources/views/documents/time-record.blade.php`.
- Routes, under `payroll.view` and throttled:
  - `GET /payroll/time-records`;
  - `GET /payroll/time-records/export.{pdf|xlsx}`;
  - `GET /payroll/time-records/{employee}.{pdf|xlsx}`;
  - `GET /payroll/runs/{run}/time-records.{pdf|xlsx}` (not for a 13th-month run).
- `PayrollDocuments::timeRecords()` and `timeRecordsFilename()`.
  `PayrollSpreadsheets::timeRecordsXlsx()`.
- `PayrollScreens::timeRecords()` builds the page.
- `PayrollPeriods::label()` is now where a period's label is written;
  `PayrollRun::periodLabel()` calls it.

## Web

- `pages/payroll/time-records.tsx` (new), `features/payroll/components/time-record-dialog.tsx`
  (new), `features/payroll/time-records.ts` (new).
- `payroll-nav.tsx`: the **DTR** section. It is not called "Time records", which is
  already Attendance's.
- `pages/payroll/run.tsx`: the export menu's *Daily time records*.
  `payslip-dialog.tsx`: the **DTR** button.
- `features/payroll/routes.ts` and `types.ts`.

## Tests

- `tests/Unit/Payroll/TimeRecordsSplitTest.php` (new, 11 tests): sessions, the split
  point, the morning and afternoon split, overnight shifts, clock faces and durations.
- `tests/Feature/Payroll/TimeRecordsTest.php` (new, 10 tests): a week's placement and
  totals; the page; today still clocked in; the default period; one person's PDF and workbook; the workbook's
  cells; the PDF's content; everyone and a run's export; validation; permissions and
  another workspace's employee.

## Notes

- Reading or downloading a DTR changes nothing, so it is not activity-logged.
- People cannot download their own DTR yet; their days are under Attendance.
