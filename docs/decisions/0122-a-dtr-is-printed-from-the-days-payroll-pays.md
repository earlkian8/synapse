# 0122 — A DTR is printed from the days payroll pays

- **Status:** Accepted
- **Date:** 2026-12-17
- **Related:** [0038 — Attendance policies](./0038-attendance-policies-presets-and-typed-options-snapshotted-per-day.md),
  [0079 — Shape fences and a clock per site](./0079-shape-fences-and-a-clock-per-site.md),
  [0118 — Payroll is worked out from the time records](./0118-payroll-is-worked-out-from-the-time-records.md);
  module doc: [Payroll](../modules/payroll.md).

## Context

A payroll in the Philippines is filed with each person's **daily time record (DTR)**:
one row a day, with the morning's arrival and departure, the afternoon's arrival and
departure, and the time late or under. The person signs it, and a supervisor verifies
it against the office hours. The paper form most companies copy is the Civil Service's
Form 48.

SYNAPSE had the days but not the paper. Payroll (ADR 0118) pays from the attendance
day matrix, and the attendance screens show it, but nothing printed one person's days
in the form HR files and people sign. HR had to rebuild each DTR by hand from the
attendance export, which is the copying ADR 0118 set out to end.

## Decision

- **The DTR is a Payroll section, read from the payroll's own source.** Payroll → DTR
  (`payroll.view`) builds each person's record with `TimeRecords`, from the same
  `AttendanceRangeQuery` cells a run pays from. Every status and minute is the saved
  day's. A DTR cannot disagree with the payslip it supports. Only the punches are read
  beside the matrix, to place the day's times in their columns.
- **Who and when.** A DTR covers at most a pay period: 62 days, the longest a regular
  run may be. It lists everybody employed on any day of it (`PayrollRoster`), by
  surname, optionally one department or a search. The screen offers this and the last
  pay period and this and last month, or any dates.
- **Morning and afternoon.** The day's punches are played into stretches on the clock:
  a clock-in or a break's end starts one, a break or a clock-out ends one. The stretches
  are split at the shift's midpoint, which is the middle of its lunch gap, the middle of
  a one-piece shift, or noon when there is no shift.
  - All before the split is the morning; all after it is the afternoon.
  - One stretch across it is an arrival in the morning and a departure in the afternoon,
    with no lunch punched.
  - With several breaks, the one nearest the split is lunch. Any other break is named
    in the remarks ("Break 10:00 AM–10:15 AM").
  - A time on another day than the work date (a night shift's clock-out) carries its
    offset (+1). Times are read on the day's own clock (ADR 0079).
- **What it shows per day:** the four times; worked, late, undertime and overtime in
  hours and minutes; and remarks: absent, rest day, the holiday's name, leave (paid,
  unpaid, half day), half day, no clock-out, work on a holiday or rest day, overtime
  awaiting approval, a clock-out written automatically, and days entered by HR.
  Today, clocked in and not out yet, is "still clocked in": the day is still going,
  so it is not counted as a missed clock-out.
  **Totals** sum the days so far, with overtime both whole and approved, since only
  approved overtime is paid.
- **Three ways out, each as PDF or Excel:**
  - one person, from their record or a payslip;
  - everybody on the screen, by its filters;
  - a run's people over the run's dates, from the run's Export menu. A 13th-month run
    has none: it covers the year and is worked out from pay, not days.
- **The PDF is the paper.** It is portrait A4 under the company letterhead, one person
  to a page, and fits a 31-day month. Under the days come the totals, the Form 48
  certification ("I certify on my honor…"), the employee's signature line and the
  verifier's line (the company's document signatory, when set), and a note on how
  morning and afternoon were split.
- **The workbook is for working with.** A summary sheet comes first, then a sheet per
  person laid out like the paper. Times are Excel times and durations Excel durations,
  so they sort, sum and reformat. Text is written as text, so a name never runs as a
  formula.
- **One file holds at most 150 people**, so it is written within one request. Anything
  larger is refused with a toast that says to download a department at a time. A
  31-day page renders in well under a second.

## Consequences

- The DTR is only as right as the attendance. A wrong policy shows on the DTR before it
  shows on a payslip, which is where HR should catch it. The remarks name what to fix
  (no clock-out, overtime awaiting approval).
- Morning and afternoon are worked out, not stored. A company whose people punch only
  in and out gets a morning arrival and an afternoon departure, and the PDF says how
  the split was made.
- Nothing is written: reading or downloading a DTR changes no record, so it is not in
  the activity log. Like the run's other exports, it needs `payroll.view`.
- Self-service is not built. People do not download their own DTR yet; their days are
  on **My attendance**.
