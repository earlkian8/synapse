# 0114 — People lay out their own reports, and download them as PDF, Excel or CSV

- **Status:** Accepted
- **Date:** 2026-12-07
- **Related:** [0099 — Each breakdown is a decision brief](./0099-each-breakdown-is-a-decision-brief.md)
  (the predictive reports); [0077 — An exit's papers are generated as PDFs](./0077-an-exits-papers-are-generated-as-pdfs.md)
  (the renderer and letterhead the PDF reuses); module doc: [Reports](../modules/reports.md#layouts).

## Context

A report had one shape: its author's columns, in its author's order, under its
author's headings, downloaded only as a CSV of all of them. People asked for three
things it couldn't do:

- **Choose what goes in.** Some want the masterlist as just names and emails. Some
  want everything except the hire date. Some need a field the report didn't show at
  all: the masterlist had no email column.
- **Lay it out for the file.** A PDF to sign and file, with the company letterhead,
  page numbers and the filters it covers. An Excel workbook that sorts and totals. A
  CSV with semicolons for a payroll system set up for a decimal comma.
- **Keep it.** Make the same "Payroll handoff" every cut-off without rebuilding it,
  and give the whole HR team the same one.

## Decision

**A report's layout is the person's to choose, by name, from what the report
declares, and every file is made from it.**

- **A layout** (`LayoutSettings`) is: the chosen columns in order, each under the
  report's heading or the person's own; a sort; a title; and how each file is made.
  The PDF has paper, orientation (*fit columns* turns landscape past six) and seven
  parts: letterhead, what it covers, totals, charts, row numbers, page numbers and
  signature lines. The workbook can have an *About* sheet. The CSV has a separator
  and a byte-order mark.
- **The extended catalogue.** A report declares every column it can show. Columns
  beyond its own are marked `optional` and appear only when someone adds them: the
  masterlist's email, phone, names, gender, civil status, manager, regularisation
  date and years of service, and their like in the other nine reports.
- **What is never a column.** Pay, government numbers (TIN, SSS, PhilHealth,
  Pag-IBIG), bank details, home address and birth date are on
  `EmployeeDisclosure::WITHHELD`. They are not offered as columns, optional or
  otherwise, so no layout can export them. A test fails if a report ever declares one.
- **Only what the report declares.** Every layout, whether saved, shared or tried out
  in the URL, is read through `LayoutSettings::from()` against its report. A column
  the report doesn't declare is dropped, and headings and titles are bounded. A layout
  chooses from a report and never widens it.
- **One run, every surface.** The screen and the three files read the same `layout`
  and `view` query. Rows are sorted and cut to the layout's columns. Totals and charts
  are still worked out from every row, before the cut, so a layout never changes a
  figure.
- **The model reads the report, not the layout.** The AI insights digest and the
  assistant's `run_report` sample only the report's standard columns. A layout's
  extras, such as an email or phone number, never reach a model.
- **Saved layouts.** A layout is kept by name, per report, by whoever saved it. It can
  be shared with the company; sharing takes the new `reports.share-layouts` permission
  (given to HR Managers). A shared layout can be changed or removed only by its keeper
  or by someone who may share. Each person can choose the layout a report opens on;
  `layout=standard` opts out. Taking a layout back from the company clears it as
  anyone else's default.
- **Every download is logged** (`exported`, log `reports`) with its format, row count,
  columns and filters. Saving, changing and removing a layout are logged too.
- **A PDF holds at most 1,000 rows.** Dompdf takes about 9 ms a row once the register
  is drawn as fixed-width tables of fifty, so 1,000 rows take about ten seconds and
  fifty pages. As one table, 2,000 rows took close to a minute. Excel and CSV have no
  limit.
- **Excel is a real workbook** (PhpSpreadsheet): numbers and dates are typed, the
  header is frozen with filter buttons, and it is set to print on the layout's paper.
  Every text cell is written as text, so a formula typed into a record never runs.
  The CSV uses the same guard (`FormulaGuard`, now shared with the data export).

## Consequences

- People get the report they need without asking for a new one, and the same layout
  every time.
- A new report gets layouts for free. Its extras are just columns marked `optional`,
  filled by `rows()` on every row.
- Rows carry their extras even when no one shows them. That costs a few fields per
  row, and it keeps one `rows()` behind every surface.
- The CSV is unchanged by default except for the byte-order mark, which is now on.
  Systems that reject the mark can turn it off in the layout.
- PhpSpreadsheet is a new dependency (`phpoffice/phpspreadsheet` ^5).
