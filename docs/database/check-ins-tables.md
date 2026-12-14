# Database: check-ins tables

The tables behind [Check-ins](../modules/check-ins.md): `check_ins`, created by
`2026_11_05_000000_create_check_ins` (ERD §9; see
[ADR 0102](../decisions/0102-confidential-mood-check-ins-and-what-only-your-records-hold.md)),
and `check_in_pulses`, created by `2026_12_08_000000_create_check_in_pulses` (see
[ADR 0115](../decisions/0115-attrition-reads-how-people-say-the-job-feels.md)).
`2026_12_14_020000_check_in_rhythms` gave `check_ins` its rhythm (see
[ADR 0120](../decisions/0120-check-ins-come-at-the-companys-own-rhythm.md)).
Tenant-scoped (`organization_id`). **Confidential:** no screen, API, assistant tool or
export reads a row for anyone but its owner; HR reads `CheckInResults` aggregates for
groups of five or more. Excluded from Data Export (`DataExportCatalogue::EXCLUDED`).

## `check_ins`

One employee's answers for one period of their company's rhythm: a day, week, two
weeks, month or quarter. A **full** row holds all six answers; a **quick** one, the mood
alone.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `organization_id` | FK → organizations | Tenant; `cascadeOnDelete`. |
| `employee_id` | FK → employees | Whose answers; `cascadeOnDelete`. Read only to show the person their own months. |
| `department_id` | FK → departments, nullable | Where they worked when they answered, so a team's past months stay its own when someone moves; `nullOnDelete`. |
| `rhythm` | string(12), default `monthly` | The rhythm it was asked at: `daily`, `weekly`, `fortnightly`, `monthly` or `quarterly` (`CheckInRhythm`). Kept when the company changes rhythm. |
| `period` | date | The period's first day, on the organisation's clock (`CheckInRhythm::startOf`). |
| `full` | boolean, default true | Whether all six were asked. False for a quick check-in. |
| `mood` | tinyint | 1 (rough) – 5 (great). Always answered. |
| `satisfaction` | tinyint, nullable | 1 (very dissatisfied) – 5 (very satisfied); single-item job satisfaction. Null on a quick row. |
| `energy`, `enthusiasm`, `immersion` | tinyint, nullable | UWES-3, each 0 (never) – 6 (always, every day). Engagement is their mean. Null on a quick row. |
| `leave_thoughts` | tinyint, nullable | 1 (never) – 5 (always): "How often have you considered leaving your job?" Null on a quick row. |
| `note` | text, nullable | For the person alone; **encrypted** (`encrypted` cast) and `$hidden` from serialisation. |
| `submitted_at` | timestamp | The last time it was saved; answering again in the period changes the row. |
| timestamps | | |

**Indexes:** unique (`employee_id`, `rhythm`, `period`), so a weekly row and a monthly
row starting the same day are different check-ins; (`organization_id`, `period`);
(`organization_id`, `department_id`, `period`). Rolling the migration back deletes every
row that isn't a full monthly one, since the old shape can't hold them.

Not activity-logged when answered: who answered is as confidential as what. Turning check-ins
on or off (`organizations.check_ins_enabled`) and setting the rhythm
(`organizations.check_in_rhythm`) are logged under `check-ins`.

## `check_in_pulses`

One employee's quarterly answers for one quarter. **Not confidential**: the person is
told before answering that the attrition-risk reading uses them and that HR sees the
answers that moved it. Each answer is the code the attrition model reads (see the
question table in [Check-ins](../modules/check-ins.md#the-quarterly-questions)). Also
excluded from Data Export, and not activity-logged when answered.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `organization_id` | FK → organizations | Tenant; `cascadeOnDelete`. |
| `employee_id` | FK → employees | Whose answers; `cascadeOnDelete`. |
| `quarter` | date | The quarter's first day, on the organisation's clock (`CheckInPeriod::quarter()`). |
| `period` | date | The period whose check-in they were given with. They change only with that check-in. |
| `job_security`, `deserved_promotion`, `training_useful` | tinyint, nullable | 0 No, 1 Yes. |
| `work_life_balance` | tinyint, nullable | 0 Difficult, 1 Medium, 2 Easy. |
| `exhaustion`, `physical_stress` | tinyint, nullable | 0 No, 1 Sometimes, 2 Yes. |
| `commitment`, `environment_satisfaction` | tinyint, nullable | 0 Low, 1 Medium, 2 High. |
| `submitted_at` | timestamp | The last time it was saved. |
| timestamps | | |

A null answer was skipped. A row with every answer null is "not this quarter".

**Indexes:** unique (`employee_id`, `quarter`); (`organization_id`, `quarter`).

`organizations.check_in_pulse_enabled` (boolean, default true) says whether the check-in
asks them; turning it on or off is logged under `check-ins`.
