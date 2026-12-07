# Database: reports tables

The tables behind report layouts in [Reports](../modules/reports.md#layouts), created by
`2026_12_07_010000_create_report_layouts`
([ADR 0114](../decisions/0114-people-lay-out-their-own-reports.md)). Both are
tenant-scoped (`organization_id`, cascade on delete). The reports themselves have no
tables: each reads the modules' own.

## `report_layouts`

A named layout of one report: its columns, their order and headings, its sort, its
title, and how its PDF, Excel and CSV files are made.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | Addressed by hashid in URLs (`?layout=`). |
| `organization_id` | FK → organizations | Tenant. |
| `user_id` | FK → users, nullable | Who keeps it. `nullOnDelete`: a shared layout outlives its keeper; a personal one is then offered to nobody. |
| `report_key` | string(60) | The report's slug, e.g. `employee-masterlist`. Not a foreign key: reports are classes in `ReportRegistry`. |
| `name` | string(80) | Unique among the keeper's own layouts of the report (checked in `ReportLayoutRequest`). |
| `shared` | boolean, default false | Offered to everyone in the company who may run the report. Setting it takes `reports.share-layouts`. |
| `settings` | json | `columns` [{key, label or null}], `sort` {key, direction} or null, `title`, `pdf` {paper, orientation, letterhead, filters, summary, charts, row_numbers, page_numbers, signature}, `csv` {delimiter, bom}, `excel` {about_sheet}. |
| timestamps | | |

**Indexes:** (`organization_id`, `report_key`).

`settings` is never used as stored. It is read through `LayoutSettings::from()`
against the report, so a column the report no longer declares is dropped, and an
option missing from an older row takes its default.

## `report_layout_defaults`

The layout a person's report opens on: one per person per report, their own or a
shared one.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `organization_id` | FK → organizations | Tenant. |
| `user_id` | FK → users | `cascadeOnDelete`. |
| `report_key` | string(60) | |
| `report_layout_id` | FK → report_layouts | `cascadeOnDelete`: the default goes when the layout goes. |
| timestamps | | |

**Indexes:** unique (`organization_id`, `user_id`, `report_key`).

Taking a layout back from the company deletes it as anyone else's default
(`ReportLayouts::update()`), and a default the person can no longer use is ignored.

## Data export

Neither table is in the company's data export. Both are in
`DataExportCatalogue::EXCLUDED`, because they hold settings for the app, not the
company's records. The records a report reads are exported in their own datasets.
