# Attendance

The **Daily Time Record (DTR)**: employees clock in/out (and breaks) from the web or a
mobile app; HR sees the whole team's day, corrects records, and approves. Worked hours,
lateness, undertime and overtime are computed server-side against **the shift that
applies to that person on that day**, on the **organisation's clock** — or their base
site's, when it keeps its own ([ADR 0079](../decisions/0079-shape-fences-and-a-clock-per-site.md)). The *why* is in
[ADR 0010](../decisions/0010-attendance-and-mobile-api.md) (the two-table punch model +
the token API for mobile), [ADR 0036](../decisions/0036-attendance-judged-in-local-time-on-shift-anchored-dates.md)
(local time, shift-anchored work dates, frozen rules, holidays) and
[ADR 0037](../decisions/0037-schedules-are-templates-assignments-are-dated-a-resolver-decides-the-day.md)
(day patterns, dated assignments, roster overrides, the resolver) and
[ADR 0038](../decisions/0038-attendance-policies-presets-and-typed-options-snapshotted-per-day.md)
(attendance policies, the day evaluator, minute buckets and flags — detailed in
[Attendance Policies](./attendance-policies.md)) and
[ADR 0040](../decisions/0040-punch-capture-geofences-device-ingestion-and-records-for-devices.md)
(geofences, capture rules, offline punches — the sites themselves are in
[Work Locations](./work-locations.md); its scanners are gone, per
[ADR 0054](../decisions/0054-no-kiosks-or-biometric-scanners.md), and the kiosk came
back paired and PIN-protected, per
[ADR 0092](../decisions/0092-kiosks-for-people-without-a-phone-a-paired-device-and-a-pin-of-their-own.md),
detailed in [Attendance kiosks](./attendance-kiosks.md); and the QR station, a changing
code scanned with one's own phone at the site, per
[ADR 0103](../decisions/0103-qr-stations-a-changing-code-scanned-at-the-site.md),
detailed in [QR stations](./attendance-qr-stations.md))
and [ADR 0041](../decisions/0041-attendance-days-close-themselves.md) (the end-of-day
job, recompute when inputs change, reminders) and
[ADR 0042](../decisions/0042-no-attendance-requests-or-periods-the-roster-is-setup.md)
(requests and periods removed) and
[ADR 0090](../decisions/0090-the-roster-is-attendances-and-departments-bring-their-positions.md)
(the roster is a section of Attendance again); this is the *how*.
Everything is tenant-scoped (ADR 0005).

> Status: **Active** · Route prefix: `/attendance` · API prefix: `/api` (Sanctum)
> Sidebar: Workforce → Attendance, for `attendance.view`, `attendance.roster.view`,
> `attendance.kiosks.manage`, `attendance.qr.manage`, `attendance.qr.display` or
> `attendance.clock` (a roster-only viewer lands on the roster, a kiosk-only manager on
> the kiosks, a QR-only one on the QR stations, and somebody who only clocks themselves
> in on **My attendance**). Sections (`AttendanceNav`, in the page header): **My
> attendance** ‖ **Time records** · **Shift roster** · **Kiosks** · **QR stations**, each
> shown only to whoever may open it.

## Surfaces

- **`/attendance`** — the **HR attendance workspace**. It is laid out with the shared
  Workforce table kit ([ADR 0047](../decisions/0047-workforce-list-pages-share-one-table-kit.md)),
  so every view below is a table paged in the browser. It has stat tiles (present / late /
  absent / on-leave / avg hours), a **period-aware stepper** (prev / today / next +
  picker, stepping by day / week / month — "today" is the organisation's), search +
  department filters, and tabs over the same roster (which is built from *every*
  employee, so people with no punches still appear as **Absent** / **Holiday** /
  **Day off** / **On leave**):
  - **Today's Log** — an **exceptions table** above a sortable **daily log**. The
    exceptions table has one row per problem: the person, the kind of exception and
    the detail. The kinds are missing time-out, badly late, unscheduled absence, **half
    day**, **punched away from the site**, **closed automatically** and **clock was
    off**. Each row has **Resolve** (or **View**). When
    there are none, it collapses to an "All clear" line. The daily log shows avatar +
    name, time in / out, computed hours, a **status pill** and an **anomaly flag** (late
    by N, missing time-out, left early, unscheduled absence, a half day, a break that
    ran over). A row opens the day, and its menu can also edit or add punches. A **status filter** narrows it
    (present / late / half day / … / holiday), and on today's date offers **Not clocked
    in yet**: people due at work whose shift has started and who have not clocked in,
    leaving out leave and holidays.
  - **Weekly View** — a table: employees down, Mon–Sun across, each cell a status tile
    (a holiday tile names the holiday), with the legend in the card's footer. Clicking a
    cell or a weekday header jumps to that day's log.
  - **Monthly Report** — one summary row per employee (present days, late count, **half
    days**, absences, holidays, overtime — with how much of it **awaits approval** — a
    **night** column when any policy counts night work, attendance-rate %) with an inline
    worked-hours **sparkline**. Every count column sorts. A holiday is neither attendance nor absence, so it stays
    out of the rate; a half day counts as attended. **Payroll summary** downloads the
    month as the [period summary](./attendance-policies.md#payroll-period-summary).
  Opening any record reveals the **day-detail modal** — centred, like every other detail
  surface in the app, and read top to bottom in the order somebody checks a day: the
  header states who and when (person, status, date, **the schedule, holiday and
  attendance policy the day was judged by**, and whether it was entered by hand), a
  **totals band** under it (worked / regular / break / late / overtime — noting overtime
  that awaits approval — plus night, rest-day and holiday minutes when the day has any)
  stays put while the body scrolls, and the body opens with the day's **flags** as chips
  ("Half day", "Unpunched break deducted", "Overtime awaiting approval", …) before the
  **punch trail**, the remarks and the sign-off. Under the trail sit the punches an edit
  **replaced**, struck through.

  Each punch is one row — time, source, GPS pin, note — with a **capture line** under it
  (on site or off, with the nearest site and the distance — "Off site: 1.2 km from Main
  Office"; **sent offline** with when it arrived; the clock's
  skew when it was off) and **the photo taken at it on that row**, large enough to recognise a face and opening full-size in a new tab. A
  punch with no photo still gets a tile, saying which of three things happened: the
  source never takes one (a web punch, or HR's entry), the mobile app was expected
  to and did not, or the file has since gone. "No evidence" and "evidence missing" are
  different findings, and an empty space states neither. The section header counts them
  ("4 punches · 2 with a photo"), and the remarks and approval blocks are likewise always
  drawn — an unwritten remark says so rather than leaving a gap. HR actions (correct,
  **re-apply rules**, **sign off**, delete) sit in a pinned footer.

  **Recording or correcting a day** opens its own centred modal, with the four punches on
  one row in the order they happen and a running read-out of what they add up to
  ("8h 30m worked after a 45m break") — lateness and overtime stay the server's, since
  they need the employee's schedule. Times are readings on the day's clock (the
  organisation's, or the person's site's) for the work date; one earlier than the time before it is the next morning, so a night
  shift is entered as in 22:00, out 06:00.

  **Re-apply rules** (page header, `attendance.manage`) re-judges every recorded day
  in the period on screen — the day, week or month, narrowed to the department filter —
  by each employee's current schedule, attendance policy and the holiday calendar, in
  date order. See *Frozen rules* below.
- **`/attendance/me`** — employee **self-service**: a live **clock card** (the
  organisation's time and date) whose primary button flips with the day's state
  (Clock in → Start break → End break → Clock out), capturing geolocation (and an optional
  selfie) on each punch; plus today's punch timeline, a this-month summary, and recent DTR
  history. The summary is four stat tiles and the history is a paged table. A missed or wrong punch is fixed by HR's manual entry. The card shows the
  **current shift**: a night-shift worker at 02:00 sees the shift they started last
  night, not an empty new date.
- **The assistant** reads attendance two ways (see *Assistant*): `find_attendance`
  lists an employee's records on request, and — when a chat turn is *about* somebody —
  the module contributes a 30-day read-out (days worked against days scheduled, punctuality, absences, half days,
  holidays, average hours, overtime and how much of it awaits approval, night, rest-day and
  holiday minutes, over-long breaks and the last five days) to the retrieved brief the answer
  is composed from. Anybody's needs `attendance.view`; your own needs nothing, because
  `/attendance/me` needs nothing. See
  [ADR 0035](../decisions/0035-assistant-answers-from-a-retrieved-brief.md).
- **Mobile API** (`/api`, token-authenticated) — the same clock engine for the DTR app:
  `POST /api/auth/login`, `GET /api/attendance/today` (the current shift, as on the web
  card), `POST /api/attendance/punch` (with GPS; it still accepts a photo, which the app no longer takes, ADR 0117), `GET /api/attendance/records`,
  `GET /api/attendance/summary`. The session payload's `employee.timezone` (the base
  site's clock, else `organization.timezone`) is the clock the app shows times on; a
  day carries its own `timezone`. A punch may carry `client_id` (a resend returns
  `duplicate`), `punched_at` (the phone's time, for a punch queued offline) and
  `sent_at` (the phone's clock when it sent, to measure skew) — see
  [Mobile App](./mobile-app.md).
- **The shift roster** — the *plan* the record is judged against — is the module's
  other section: see [Shift Roster](#shift-roster) below.
- The board's **Sign off N days** and **Re-apply rules** sit in its toolbar, before the
  exports and manual entry; the header holds the sections.

The daily log stays a per-person table — the right tool for "what happened today" — while
the weekly/monthly tabs give the depth and the exceptions table gives the utility (so it
reads as an ERP module, not a spreadsheet with a stylesheet). Self-service is a **single
big clock**, the way a punch clock should feel.

## Data model

Two tables hold the record and three more where punches come from (see [attendance tables](../database/attendance-tables.md));
three more hold the plan (see [scheduling tables](../database/scheduling-tables.md)):

- **`attendance_records`** — one row per employee per day: what the day is judged
  against (`work_schedule_id`, the schedule's clock-face `scheduled_start/end`, the shift
  as UTC instants `scheduled_start_at/end_at`, and the frozen `rules`), the derived
  `status` and `flags`, the minute totals (`worked / break / late / excused late /
  undertime`) and the **buckets** (`regular / overtime / approved overtime / night /
  rest day / holiday`, ADR 0038),
  `first_in_at` / `last_out_at`, an `is_manual` flag, `remarks`, and the sign-off
  (`approval_status` — derived — `approved_by/at` and
  `signed_off_overtime_minutes`), and `closed_at` — when the end-of-day job handled a
  forgotten clock-out. Unique on `(employee_id, work_date)`.
- **`attendance_punches`** — the raw punch events the summary is built from: `type`
  (`clock_in | clock_out | break_start | break_end`), `punched_at`, `source`
  (`web | mobile | kiosk | manual | system`; a punch recorded before ADR 0054 may say
  `biometric`, and keeps it), the `attendance_kiosk_id` it was made at (ADR 0092), GPS
  (`latitude / longitude / accuracy`), an optional `photo` selfie, a `note`, and
  `recorded_by` (null when self-punched). What capture established (ADR 0040): the
  nearest `work_location_id`, `distance_meters`, `within_geofence`; the address it came
  from (`ip_address`, `ip_network`), whether that is an office network (`on_network`)
  and whose (`network_location_id`, ADR 0119); the phone's own
  `external_id` for a queued punch; `device_punched_at` (the phone's time for an offline
  punch), `received_at` and
  `clock_skew_seconds`. Soft-deleted when an edit replaces it.
- **`work_locations`** / **`work_location_networks`** / **`employee_work_locations`** —
  sites, their fences and office networks, and who is based where
  ([Work Locations](./work-locations.md)).
- **`work_schedule_days`**, **`employee_schedule_assignments`** and
  **`shift_roster_entries`** — a template's cycle, who works it over which dates, and the
  one-off overrides (ADR 0037).

## How it computes

The punch engine and calculator are **canonical support classes** (`app/Support/Attendance`)
shared by the web, the mobile API and the assistant, so a punch behaves identically
everywhere.

### Local time

Storage is UTC; judgement is on the organisation's clock (`organizations.timezone`, set
on the [Company Profile](./company-profile.md)). `App\Support\OrganizationClock` is the
only code that knows the zone — `now()`, `today()`, `at($date, $time)` (a wall-clock
reading as the UTC instant it names), `localDate()` and `local()`. The board's "today",
the self-service month, the assistant's 30-day window, the export's time columns and the
seeder all read it. The web app and the mobile app format times with the same zone.

**A site's clock** (ADR 0079). A work location may keep its own `timezone`. A person is
judged on their base site's (`WorkLocation::timezoneFor()`, the primary or only site),
else the organisation's. Every `OrganizationClock` method takes an optional zone;
`ShiftResolver` puts it on the `ResolvedShift` (`inZone()`), so the shift's instants and
windows are that clock's; `workDateFor()` turns the date over at that site's midnight;
and `DayRules` **version 4** snapshots the `timezone` the day was judged on (null = the
organisation's). `AttendanceRecordResource` exposes it, and the board, the drawer, the
weekly grid, exceptions, manual entry, My attendance and the app show each day's times
on it.

### Which shift applies

**`ShiftResolver::for(employee, date)`** is the only answer to "what is this person due
to work?" — the board, the roster, the punch engine, the mobile session and the assistant
all ask it. It walks one precedence chain, most specific first:

**roster override → dated assignment → `employees.work_schedule_id` → department default
→ the primary work location's default → organisation default → fallback** (Mon–Fri
08:00–17:00, eight hours).

It returns a `ResolvedShift`: the day's `type`, whether it is a working day, its
`segments` as clock-face pairs *and* as ordered UTC instants (each rolled past the one
before it, so a split shift's evening half stays after its morning half), required and
grace minutes, the core and accept windows, the schedule's name, and **`source`** — which
link in the chain won, so the roster can say *why*. `forMany()` answers for a whole roster
over a whole range in **six queries whatever the range**.

A template's cycle is indexed by weekday for a week, and by days elapsed from its anchor
(plus the assignment's `cycle_offset`) for a rotation — so two crews four apart on a
four-on, four-off shift never work the same day.

### The work date

**`AttendanceClock::workDateFor(employee, instant, type)`** decides which day a punch
belongs to:

1. an **open shift** — clocked in within its policy's `max_shift_span_minutes` (16 hours
   by default) and not out — claims it, so a night shift's 06:00 clock-out closes the day
   that opened at 22:00;
2. otherwise a **clock-in** belongs to today's or yesterday's *working* day whose window —
   from the policy's `early_clock_in_minutes` (4 hours by default) before its start to its
   end — contains it, so a 21:30 or a late 00:30 clock-in belongs to the 22:00 shift;
3. otherwise the calendar date on the person's clock (their site's, else the
   organisation's).

### Punching

**`AttendanceClock::capture(employee, type, context)`** — which `punch()` wraps — runs
in a transaction with a row lock on the employee: return the punch already received
under the same phone client id, resolve the work date, find the day (or build it
**unsaved**, with its rules frozen), and then, for every punch (web, mobile, kiosk, manual):
the policy allows the
source, an offline punch is inside its window, the transition is valid **at the instant
given** (no double clock-in, no clock-out before clock-in, breaks only while clocked
in — counting punches recorded after it), and the capture rules hold (a web punch
from the office network when the policy requires it, the kiosk or browser-QR photo).
Before those, it judges the address the punch came from against the office networks
of the person's sites (`OfficeNetworks::check()`, ADR 0119). Then it **places** the
punch — the nearest site, the distance and the fence verdict — and refuses a person
under a `block` geofence whose punch isn't on site by the policy's `on_site_checks` and
`on_site_match` (`AttendancePolicySettings::onSite()`). The refusal names what was
missing: the fence, the office network, or both. A kiosk punch is placed at the
kiosk's site (`placeAtKiosk()`, ADR 0092). Only then does it save the day, write the
punch (with its network columns) and recompute. After the write,
`OfficeNetworks::learnFromPunch()` may learn the site's address from agreeing punches. **A refused punch writes nothing**, and keeps no photo either.
**A policy's photo is asked only where a camera works** (ADR 0117): a kiosk, and a QR
code scanned in a browser. A phone punch, and a QR punch from the app, are not refused
for having none; `QrScans::punch()` passes the ticket's `client` (`app | browser`) to
the clock for this.
**The photo is kept first**, by `PunchPhotos::store()` (ADR 0116), which every punch
endpoint uses: the app's, the web's, a kiosk's and a QR station's. A photo the storage
won't take is refused on the `photo` field alone ("The photo couldn't be saved on the
server.") and logged. Before, the uploads disk's `false` was saved as the path "0", a
photo that didn't exist, which met a selfie requirement. A photo larger than PHP accepts
says so ("It may be too large") instead of Laravel's "failed to upload"
(`PunchPhotos::MESSAGES`). There is one mode: the
scanners' `record_only` went with them (ADR 0054). `nextExpected()` / `allowed()` drive the
UI's buttons; `currentRecord()` is the day the clock card shows. `applyManualPunches()`
backs HR manual entry and corrections; the punches it replaces are soft-deleted, so a
fixed day keeps what it said before.

### Frozen rules

When a day opens, `AttendanceClock::snapshot()` stores the resolved shift's edges, its
instants (the end rolled to the next morning when it is at or before the start) and a
**`DayRules`** snapshot in `rules`: `grace_minutes`, `required_minutes`, `is_working_day`,
`work_schedule_id`, `schedule_name`, `holiday_type`, `holiday_name`, and — from
`version: 2` — the schedule's `type`, the day's `segments`, the flexible core window as
instants, `unpaid_break_minutes` and the resolver's `source`; from `version: 3` — the
**attendance policy** the day is judged by (id, name, source and complete settings, chosen
by `PolicyResolver`); from `version: 4` — the `timezone` the day was judged on (ADR
0079). Every recompute reads the snapshot, so **editing a schedule or a
policy never changes a day already recorded**. `reapplySchedule()` — the day modal's and
the board's *Re-apply rules* — replaces it with the employee's current schedule, policy and
holiday, and is activity-logged. A record from before snapshots existed is given one from what it recorded
(the schedule it names, archived or not) the first time it is recomputed.

### The calculator

**`AttendanceCalculator::evaluate(punches, DayRules, DayContext)`** is pure — no database,
no clock — and returns a `DayResult`; `recompute()` writes one onto a record. It rounds,
pairs the punches into work and break intervals, applies the policy's break rules, judges
late and undertime, splits the minutes into buckets, applies the policy's thresholds, and
sets the status and flags — the full order and every setting are in
[Attendance Policies](./attendance-policies.md#how-a-day-is-evaluated). **Late** and
**undertime** still depend first on the snapshot's schedule type:

| Type | Late | Undertime |
| --- | --- | --- |
| `fixed` | after `scheduled_start_at`, less grace | clocked out before `scheduled_end_at` |
| `flexible` | after `core_start_at`, less grace | the worse of leaving before `core_end_at` and falling below `required_minutes` |
| `hours_only` | never | `required_minutes − worked` |

Grace is the policy's when it sets one, and the schedule's otherwise; a policy can also
stop judging lateness, or judge undertime on hours alone. Under the built-in fallback the
evaluator reaches exactly the numbers the pre-policy calculator did.

A **split shift** needs no special case: clocking out ends the on-clock stretch, so the
gap between the halves is neither worked nor break; late is against the first segment's
start and undertime against the last segment's end.

A day with no punches resolves, in order:
`on_leave` (approved leave) → `holiday` (a `regular` or `special_non_working` holiday) →
`day_off` (not a working day) → `absent`. A `special_working` holiday is an ordinary
working day. A clocked-in-but-not-out day is `incomplete`. A punched working day can be a
**`half_day`**, or `absent`, when the policy's lateness or short-day thresholds say so. A
holiday somebody worked is judged like any day, keeps its holiday in the snapshot, and its
minutes are bucketed as holiday minutes. The roster queries synthesise no-punch days
through the same `noPunchStatus()`, loading the range's holidays once — per person, as a
`HolidayMap`, since a local holiday is kept only by the people based at its sites (ADR
0078).

Leave-awareness checks approved leave covering the date, so an approved leave day is
never flagged absent.

## Sign-off

`approval_status` means *needs sign-off* and is derived on every evaluation: `pending`
while the day carries a review flag (`unapproved_overtime`, `outside_geofence`,
`off_network`, `source_not_allowed`, `clock_skew`, `auto_closed`),
`approved` once signed off, null otherwise. **Sign off** (`attendance.manage`) grants the
day's overtime as it stands (`signed_off_overtime_minutes`); the evaluator reads it back
as `DayContext::grantedOvertimeMinutes` on every evaluation, so it survives a recompute
and a re-apply, and overtime a later edit adds puts the day back to pending. Nobody signs
off their own day. **Sign off all** walks only the pending days, leaving the signer's
own.

## Shift Roster

**`/attendance/roster`** (Attendance → Shift roster) — the **plan** rather than the record:
employees down, the week across, each cell the shift `ShiftResolver` says applies, with
the schedule's name under it and a **pin** where a one-off override is in force. Its
stepper is not capped at today — planning next week is the point of it — with search and
a department filter. Clicking a cell opens the override (another shift's hours for that
date, hours of its own, or a day off, with a reason); **Assign a schedule** puts the
week's people on a shift from a date (in the toolbar). It sits beside the time records,
because planning who works when is day-to-day attendance work (ADR 0090); the schedules it
is made of stay in Company Setup. Gated on `attendance.roster.view` /
`attendance.roster.manage`; built by `ShiftRosterQuery` (the page's props by
`ShiftRosterScreen`), written by `Attendance\ShiftRosterController` through `RosterWriter`
and `ScheduleAssigner`. `/setup/roster` redirects here.

Each employee sees **their own row** in the mobile app's **My schedule**
(`GET /api/schedule`, `MySchedule`,
[ADR 0083](../decisions/0083-my-schedule-in-the-app.md)): a week at a time, from the same
resolver and holiday calendar, with their own leave on it. A day with an override says
*Changed*; the override's reason stays on the roster.

## Closing days

**`attendance:close-day`** (hourly, ADR 0041) closes each date on the organisation's own
clock, from the day after `organizations.attendance_closed_through` (at most seven days
back) up to yesterday:

1. **Materialise** — everybody due at work that date (active or on leave, hired by then)
   with no record gets one once their shift has ended: `absent`, `on_leave` or
   `holiday`, snapshot included. Rest days are not written.
2. **Forgotten clock-outs** — once `max_shift_span_minutes` has passed since the
   clock-in, the day's policy decides: `flag` leaves it for HR; the two auto-close
   actions write a `clock_out` with `source = system` at the shift's end (plus the
   policy's minutes), flagged `auto_closed` and so pending sign-off. The record gets
   `closed_at` either way.
3. **Digest** — once nothing about the date is still waiting, `attendance_closed_through`
   advances and each holder of `attendance.view` gets one notification of the date's
   exceptions (a manager without it gets their own reports').

**Recompute when inputs change.** `AttendanceInputs` watches leave, holidays, schedule
assignments and roster entries, and dispatches `RecomputeAttendanceRange` after the
response over the dates a change touches: every recorded day is re-evaluated and its
holiday re-read, a day that records nothing anybody did is re-judged by the current
plan, closed working days with no record get one (never before
`attendance_closed_from`). A day somebody punched
keeps its schedule and policy. A location change queues nothing.

**Reminders.** `attendance:remind` (every 15 minutes) tells anybody whose working shift
started at least the policy's `reminders.clock_in_after_minutes` ago and who has not
clocked in — once per shift, never on leave, a non-working holiday or a rest day. Off
unless the policy sets the minutes.

## Maintenance commands

- **`php artisan attendance:recompute {--organization=} {--from=} {--to=} {--dry-run}`** —
  gives every day without a snapshot the snapshot it should have had, recomputes each day
  in range from its punches, and prints a table of the days whose status or totals moved
  ("late: 0 → 30"). `--dry-run` prints the same and writes nothing. Organisations are
  walked one at a time on their own clocks; `--organization` takes an id or a slug. It
  never re-applies a *changed* schedule or policy to a day that has a snapshot — that
  stays HR's explicit action. It walks days in date order, and it is how the minute
  buckets ADR 0038 added are filled for days recorded before them (a pre-policy snapshot
  is judged by the built-in fallback, so no status or total moves).
- **`php artisan attendance:close-day {--organization=}`** — scheduled hourly; see
  *Closing days*. Run it once after deploying.
- **`php artisan attendance:remind {--organization=}`** — scheduled every 15 minutes.
- **`php artisan attendance:prune-orphan-days {--organization=} {--dry-run}`** — deletes the
  empty days refused overnight clock-outs used to leave: no punches, not entered by hand,
  no remarks, and the same employee's previous day left
  open. Run with `--dry-run` first.

Demo data written before ADR 0036 stored clock-face times as UTC, so it is re-seeded
rather than recomputed (`AttendanceSeeder` now writes real instants, skips rest days and
non-working holidays, and never seeds a punch that has not happened yet).

## Permissions

`attendance.view` (the board & records), `attendance.manage` (manual entry, corrections,
re-applying rules, sign-off) and `attendance.clock` (record your own punches). Built-in
roles: **HR Manager** gets all of them; **Department Head** and **Staff** get
`attendance.clock` (the Department Head also `attendance.view`). The roster is
`attendance.roster.view` / `attendance.roster.manage` (overrides and assigning schedules —
including naming an attendance policy on the assignment). Kiosks and their PINs are
`attendance.kiosks.manage` (HR Manager; [Attendance kiosks](./attendance-kiosks.md)). QR
stations are `attendance.qr.manage` and `attendance.qr.display` (HR Manager;
[QR stations](./attendance-qr-stations.md)); scanning one with the app needs `attendance.clock`, and with a phone's browser (a station set to take any phone) the employee number and kiosk PIN. The policies themselves are `setup.attendance-policies.view` / `.manage`; sites are
`setup.locations.view` / `.manage`. Assigning a schedule from the **employee profile**
reuses `employees.update` instead — it is an edit to that person's record.

## Assistant

The agent's **Attendance** capability (available with `attendance.view` or
`attendance.clock` — the latter to ask about your own days) exposes:

- **`find_attendance`** — an employee's recent DTRs (your own need no permission).
- **`record_punch`** — clock an employee in/out (gated by `attendance.manage`).
- **`find_shifts`** — "who works Saturday?", "what is Ana's shift next week?" — the
  roster, not the records, with each shift's source spelled out. Gated by
  `attendance.roster.view`; your own shifts need nothing. Capped at 31 days, 200 people
  and 40 cards.
- **`set_roster_entry`** — "put Ben on the night shift on the 20th" (gated by
  `attendance.roster.manage`).
- **`find_attendance_exceptions`** — "who hasn't clocked in?", "who is missing a
  clock-out?", "who punched outside the office this week?": not clocked in, missing
  clock-out, outside the site, auto-closed, absent, clock skew, or all
  of them (gated by `attendance.view`).

The 30-day brief also counts days punched away from the site, closed automatically, and
still missing a clock-out after closing.

**Review in chat** ([ADR 0059](../decisions/0059-assistant-covers-the-whole-system.md)). Signing days off and re-applying rules go
through `App\Support\Attendance\AttendanceReview`, which the Attendance screen's
approve, approve-all and re-apply actions now call too:

- **`find_pending_sign_offs`** — days awaiting a sign-off, with the overtime in all
  (`attendance.view`).
- **`sign_off_attendance`**, **`sign_off_pending_attendance`** (optionally one person or a
  date range) and **`reapply_attendance_rules`** (a range of at most 62 days, optionally
  one department) — `attendance.manage`, each **waiting for Confirm**; the card says how
  much overtime a sign-off grants or how many days would be re-judged. Nobody signs off
  their own day.
- The module resolves a person exactly: an ambiguous name acts on nobody.

Punches route through `AttendanceClock` and overrides through `RosterWriter`, so totals,
status, the shift a night punch belongs to, and the history left behind are the same
whoever asked. Card times are shown on the organisation's clock.
