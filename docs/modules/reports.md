# Reports

The Reports module (`/reports`) is a **decision-support analytics workspace** under
Analytics & AI. It turns the data spread across modules into views that answer the
questions a manager actually has — *what's happening?*, *what changed?* and *why?* —
with charts, machine-learning signals and an on-demand LLM narrative. Each report can
be laid out the way a person needs it and downloaded as PDF, Excel or CSV. It adds **no new data**: every report reads the same tenant-scoped models
the rest of the app does (through the global `OrganizationScope`) and reuses the
canonical query classes, so a report's figures match their source module exactly.

## One workspace, one contract

The whole module is one page: a report rail on the left, the selected report rendered
inline on the right. Switching reports and changing filters are **partial Inertia
visits** (`only: ['active']`) — the rail never reloads and the URL stays a reproducible
snapshot of the view. There is no separate "report page" to navigate to.

A report is a single class implementing `App\Support\Reports\Report`. It owns its
filters, columns, rows, **charts** and summary — one source feeding the inline table,
the totals, the charts, the downloads *and* the LLM digest, so they can never disagree.

| Piece | File | Role |
| --- | --- | --- |
| `Report` (interface) | `app/Support/Reports/Report.php` | The contract, incl. `charts()`. |
| `BuildsReport` (trait) | `app/Support/Reports/Concerns/BuildsReport.php` | Filter scaffolding + `donut()` / `bars()` / `averagesBy()` chart helpers. |
| `ReadsPredictionRun` (trait) | `app/Support/Reports/Concerns/ReadsPredictionRun.php` | The predictive reports' latest completed run, filters and person columns. |
| `ReportRegistry` | `app/Support/Reports/ReportRegistry.php` | Catalogue; filters to the viewer's permissions. |
| `MlSignals` | `app/Support/Reports/MlSignals.php` | Decision signals from the **persisted** ML runs. |
| `ReportInsights` | `app/Support/Reports/ReportInsights.php` | The LLM decision-support generator. |
| `ReportParameters` | `app/Support/Reports/ReportParameters.php` | Raw filter input → a report's declared, validated params (workspace and assistant). |
| `ReportController` | `app/Http/Controllers/Report/ReportController.php` | Workspace, `export` (PDF, Excel, CSV), AI `insights`. |
| `LayoutSettings` | `app/Support/Reports/Layouts/LayoutSettings.php` | A layout read against its report: columns, headings, sort, title, file options. |
| `ReportLayouts` | `app/Support/Reports/Layouts/ReportLayouts.php` | Which layout a run uses; saving, sharing, removing, defaults. |
| `ReportLayoutController` | `app/Http/Controllers/Report/ReportLayoutController.php` | Layout routes. |
| `ReportExporter` + writers | `app/Support/Reports/Exports/` | One run (`ReportExport`) written by `CsvReportWriter`, `ExcelReportWriter` or `PdfReportWriter`. |

### The reports

Employee Masterlist · Headcount Summary · Workforce Movement (Workforce) · Attendance
Summary (Attendance) · Leave Ledger (Leave) · Recruitment Pipeline (Recruitment) ·
Attrition Risk · Promotion Readiness · Performance Forecast (Analytics) · Audit Trail
(System). Each is gated on an existing module `*.view` permission.

The three **Analytics** reports are the workforce summary the predictive pages used to
draw ([ADR 0099](../decisions/0099-each-breakdown-is-a-decision-brief.md)). Each reads its surface's latest completed run: everyone in it with
their tier and the strongest reason (attrition, readiness) or the likely range and the
chance of the band (forecast), filtered by department, tier or band and a search.
Charts: the split by tier or band, the average by department, and, for attrition, the
inputs that raise risk for the most people. Pay is never a column.

## Decision support

Three layers turn a table into a decision:

1. **Charts** — each report's `charts(rows, params)` returns donut/bar specs derived from
   the *whole* result set (not the page on screen); the runner draws them with the same
   hand-rolled SVG primitives as the dashboard.
2. **ML signals** (`MlSignals`) — for workforce/attendance reports, the latest **persisted**
   promotion-readiness and performance-forecast run summaries ride along as chips
   linking to their analytics surfaces. Reading the stored runs (not the live
   inference service) keeps signals available even when the model API is offline.
   (Attrition Risk isn't included — it's a frontend-only demo with no persisted,
   real data to report on; see
   [ADR 0030](../decisions/0030-attrition-risk-frontend-only.md).)
3. **AI insights** (`ReportInsights` → `GeminiClient`) — on demand, the LLM is handed a
   compact digest (totals, chart aggregates, ML signals, a row sample — never the full
   table) and answers in strict JSON: a headline, *what's happening*, *what changed*,
   *why* (leaning on the ML signals), and 2–4 recommended actions. One model call per
   request; quota/overload degrade to a friendly, retryable message rather than an error.

## Request flow

1. **Workspace** (`GET /reports`, optionally `?report=`) lists the reports the user may
   run and renders the active one inline: charts + signals over the whole set, a
   paginated slice for the table.
2. **Insights** (`POST /reports/{report}/insights`) re-resolves and **re-authorises** the
   report, re-runs it from the same filters server-side (never trusting client numbers),
   and returns the LLM result as JSON. The panel is remounted per report+filters, so a
   stale narrative is never shown against changed figures.
3. **Export** (`GET /reports/{report}/export?format=pdf|xlsx|csv`) downloads the full
   result set, carrying the active filters and layout so the file matches the screen.
   CSV is the default when no format is given.

Filters are declarative, so the runner renders any report without bespoke code, and every
control patches the URL and re-fetches.

### Filter resolution (`ReportParameters`)

The workspace and the assistant both turn raw input into a report's params through
`ReportParameters::resolve()`:

- a **daterange** takes `start` / `end` as real YYYY-MM-DD dates, ordered if backwards;
- a **month** takes YYYY-MM;
- a **select** takes one of its declared options, by value or by label;
- a **search** is trimmed and capped at 120 characters.

Before, a select passed any string straight into the report's query. It also returns
the problems it found. The workspace ignores them, so a stale URL still opens on the
defaults. The assistant refuses instead of silently widening a filter to "all".

### The AI read, hardened

The `ReportInsights` digest carries report rows, and some of those are typed by
strangers: an applicant's name comes from the public careers page. Every value is now
cleaned to one bounded line. The prompt has a security block that treats the digest
as data and reports steering attempts, and the answer's fields come back as plain text
whatever shape the model returned. Before, a non-string `headline` threw.

## Layouts

People lay a report out for themselves ([ADR 0114](../decisions/0114-people-lay-out-their-own-reports.md)).
A **layout** is the chosen columns in order, each under the report's heading or the
person's own, plus a sort, a title, and how each file is made.

### Columns: the report's own and its extras

`columns()` declares every column a report can show. A column marked `'optional' =>
true` is an **extra**: it is not shown until somebody adds it, but `rows()` fills it on
every row. `LayoutSettings::standardColumns()` returns the report's own columns, the
ones without the flag; the standard layout is those, in order.

| Report | Extras |
| --- | --- |
| Employee Masterlist | First / middle / last name, email, phone, gender, civil status, manager, date regularized, years of service |
| Headcount Summary | Active, suspended, share of headcount |
| Workforce Movement | Employee no, position |
| Attendance Summary | Half days, holidays, late and undertime minutes, regular / approved OT / night / rest day / holiday hours |
| Leave Ledger | Position, half day, reason, filed on, reviewed by, reviewed on, review note |
| Recruitment Pipeline | Phone, location, headline, years of experience, rating, days in pipeline |
| Attrition Risk, Promotion Readiness, Performance Forecast | Email |
| Audit Trail | Module, IP address |

**Never a column:** `EmployeeDisclosure::WITHHELD`, which covers pay, TIN / SSS /
PhilHealth / Pag-IBIG, bank details, home address and birth date. A test fails if a
report declares one. **Never sent to a model:** the AI digest and the assistant sample
only the standard columns, so an extra never reaches Gemini.

### How a run picks its layout

The URL carries it, so a link reopens the view and a download matches it:

- `layout=<hashid>`: a saved layout the user may use (their own or a shared one);
- `layout=standard`: the report as designed, even when the user has a default;
- neither: the user's default for the report, else the standard layout;
- `view=<json>`: a layout being tried out (*Apply without saving*), read like any
  stored layout. The workspace marks it *unsaved changes*.

Everything goes through `LayoutSettings::from()`. Unknown columns are dropped, a sort
must be on a chosen column, headings are capped at 60 characters and titles at 100,
and file options must be among their choices. Rows are sorted (blanks last either
way) and cut to the chosen columns. Totals and charts come from every row first.

### Saved and shared layouts

- Saved by name per report and per person (unique among their own). Routes:
  `POST /reports/{report}/layouts`, `PUT|DELETE /reports/{report}/layouts/{layout}`,
  `PUT /reports/{report}/default-layout`.
- **Sharing** with the company takes `reports.share-layouts` (HR Managers by default).
  A shared layout is offered to everyone who may run the report. Only its keeper, or
  someone who may share, can change or remove it. Taking it back clears it as anyone
  else's default.
- **Default:** each person picks the layout a report opens on
  (`report_layout_defaults`). It goes when the layout goes.
- Saving, changing and removing are logged (`reports` log).

### Files

| Format | Made by | What it carries |
| --- | --- | --- |
| PDF | `PdfReportWriter` (Dompdf, `documents/report.blade.php`) | Paper A4 / Letter / Legal; orientation portrait, landscape or *fit columns* (landscape past six). Optional: letterhead, what it covers (filters, rows, generated by and when), totals, charts (bars; donuts as proportion bars), row numbers, "Page 2 of 5" footers, prepared-by / noted-by signature lines. At most **1,000 rows** (`ROW_LIMIT`); the register is drawn as fixed-width tables of fifty rows so Dompdf stays near 9 ms a row. |
| Excel | `ExcelReportWriter` (PhpSpreadsheet) | The table on sheet one: typed numbers and dates, bold frozen header, filter buttons, sized columns, print setup on the layout's paper with the header repeated. Optional *About* sheet: report, filters, who and when, totals, chart figures. All text written as text. |
| CSV | `CsvReportWriter` | Comma, semicolon or tab; UTF-8 byte-order mark on by default. Formula-looking text is prefixed with `'` (`FormulaGuard`). |

Every download is logged as `exported` with its format, row count, columns and filters.
File names are the layout's title, slugged, then the time on the company's clock.

### The workspace

- **Layout menu:** the standard layout, *Your layouts*, *Shared with the company*.
  When the view has unsaved changes, it offers *Save to "…"*, *Save as new layout…*
  and *Discard changes*. It also sets or clears the default, and opens *Rename or
  share…* and *Remove layout…*.
- **Customize** opens the layout sheet:
  - *Columns:* drag or arrow to reorder, type over a heading to rename it, add from
    *More from this report* and *Extra fields*;
  - *Sort and title*;
  - *File options*;
  - beside them, a live miniature of the printed page at its real paper size and
    orientation.
- **Column headings** sort the table: ascending, descending, then the report's order.
- **Download:** PDF (disabled past the row limit, with the reason), Excel, CSV, and
  *Print this page*.

## The assistant

`App\Services\Assistant\Modules\ReportsModule` runs reports from the chat
([ADR 0051](../decisions/0051-assistant-offboarding-reports-and-workspace-members.md)).
It is read-only, and it is offered to anyone who may run at least one report.

- **`run_report`:**
  - the `report` argument is an enum of the keys this user may run, and the
    permission is checked again at run time;
  - the filters are declared as the union across those reports, and one a report does
    not have is refused ("Headcount Summary has no stage filter");
  - a run returns the report's own totals, chart aggregates, ML signals, up to 10
    rows and the `/reports?…` link that reopens exactly that run;
  - the model writes the analysis itself from that, with no second model call.
- **`list_reports`** describes each report's filters and their allowed values.
- **Retrieval:** "what's our turnover this year?" reads, before the model is called,
  which reports the user can run. Where they may see it, it also reads the last
  twelve months of Workforce Movement: totals, and separations by kind and by
  department.

## Adding a report

1. Create a class under `app/Support/Reports/Reports/` implementing `Report` (use
   `BuildsReport`). Reuse an existing `*Statistics`/query class for the figures; add
   `charts()` for its decision views.
2. Register it in `ReportRegistry::REPORTS`.
3. Point `permission()` at an existing module permission; the rail, route guard and
   sidebar gate follow from it. Add the permission to the sidebar's Reports `permissionAny`
   if it's new. ML signals attach automatically for the `Workforce`/`Attendance` groups
   (see `MlSignals::SIGNAL_GROUPS`).

The charts, downloads, layouts, print and AI insights all work off the contract;
nothing else is needed. To offer extras, add them to `columns()` with `'optional' =>
true` and fill them in `rows()`. Never add a column on `EmployeeDisclosure::WITHHELD`.
