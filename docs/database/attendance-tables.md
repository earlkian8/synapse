# Database: attendance tables

The tables behind the [Attendance module](../modules/attendance.md), created by
`…_create_attendance_tables`. Both are tenant-scoped (`organization_id`). See
[ADR 0010](../decisions/0010-attendance-and-mobile-api.md) and
[ADR 0036](../decisions/0036-attendance-judged-in-local-time-on-shift-anchored-dates.md)
(the shift instants and the `rules` snapshot, added by `…_snapshot_rules_on_attendance_records`).
The **plan** the record is judged against — day patterns, dated assignments and roster
overrides — lives in [scheduling tables](./scheduling-tables.md)
([ADR 0037](../decisions/0037-schedules-are-templates-assignments-are-dated-a-resolver-decides-the-day.md)).
How the day is **judged** — the company's attendance policies — is `attendance_policies`
below ([ADR 0038](../decisions/0038-attendance-policies-presets-and-typed-options-snapshotted-per-day.md),
`…_create_attendance_policies`), which also added the minute buckets and `flags`.
`…_create_attendance_requests_and_periods` made punches soft-deletable and added the
sign-off grant; the request and period tables it created were dropped again by
`…_remove_attendance_requests_and_periods`
([ADR 0042](../decisions/0042-no-attendance-requests-or-periods-the-roster-is-setup.md)).
**Where punches come from** — `work_locations` and `employee_work_locations` — and
what capture records on each punch are below ([ADR 0040](../decisions/0040-punch-capture-geofences-device-ingestion-and-records-for-devices.md),
`…_create_work_locations_and_attendance_devices`), which also added `closed_at` for the
end-of-day job ([ADR 0041](../decisions/0041-attendance-days-close-themselves.md)). Its
`attendance_devices` table, the punch's `attendance_device_id` and the employee's
`device_enrollment_id` were dropped again by `…_remove_attendance_devices`
([ADR 0054](../decisions/0054-no-kiosks-or-biometric-scanners.md)). The kiosk came back
on its own terms with `…_create_attendance_kiosks`
([ADR 0092](../decisions/0092-kiosks-for-people-without-a-phone-a-paired-device-and-a-pin-of-their-own.md)):
`attendance_kiosks`, `employee_kiosk_pins` and the punch's `attendance_kiosk_id`, below.
QR stations came with `2026_11_16_000000_create_attendance_qr_stations`
([ADR 0103](../decisions/0103-qr-stations-a-changing-code-scanned-at-the-site.md)):
`attendance_qr_stations`, `attendance_qr_scans`, and the punch's
`attendance_qr_station_id` and `device_hash`. The migration also adds `qr` to every policy
that allowed every way to punch, and grants `attendance.qr.manage|display` to HR Managers.

## `attendance_records`

One **Daily Time Record** per employee per day — the computed summary, built from the
day's punches (never trusted from the client).

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `organization_id` | FK → organizations | Tenant. |
| `employee_id` | FK → employees | Cascade on delete. |
| `work_date` | date | The work date the shift belongs to — a night shift that ends the next morning stays on the date it started. |
| `work_schedule_id` | FK → work_schedules, nullable | Snapshot of the schedule the resolver picked for this day. |
| `scheduled_start` / `scheduled_end` | time, nullable | Snapshot of the shift's clock-face edges — the first segment's start and the last segment's end (for display). |
| `scheduled_start_at` / `scheduled_end_at` | timestamp, nullable | The shift as UTC instants, worked out in the organisation's zone; the end is the next morning when it is at or before the start. What lateness and undertime are measured against. |
| `rules` | json, nullable | The `DayRules` snapshot the day is judged by: `version`, `grace_minutes`, `required_minutes`, `is_working_day`, `work_schedule_id`, `schedule_name`, `holiday_type`, `holiday_name`, and — from `version: 2` (ADR 0037) — `type`, `segments`, `core_start_at` / `core_end_at`, `unpaid_break_minutes` and `source`; from `version: 3` (ADR 0038) — `policy`: `{id, name, source, settings_version, settings}`, the complete attendance policy the day is judged by; from `version: 4` (ADR 0079) — `timezone`, the clock the day was judged on (null = the organisation's). Changes only when HR re-applies the current schedule and policy. Null on rows from before ADR 0036 until they are recomputed; a `version: 1` snapshot still reads as a fixed shift, and a `version: 1` or `2` one is judged by the built-in fallback policy. |
| `status` | string | `present \| late \| undertime \| half_day \| absent \| on_leave \| day_off \| holiday \| incomplete`. `half_day` (ADR 0038) is very late or very short by the policy's thresholds; a threshold can also make a punched day `absent`. |
| `flags` | json, nullable | Everything more specific than the status (ADR 0038): `late`, `undertime`, `half_day`, `late_absent`, `below_minimum`, `break_deducted`, `break_exceeded`, `unapproved_overtime`, `rest_day_worked`, `holiday_worked`; and from approved requests (ADR 0039) `official_business`, `remote_work`; from capture (ADR 0040) `outside_geofence`, `source_not_allowed`, `clock_skew`, and `off_network` (ADR 0119) (and, on days judged before ADR 0054, `device_sequence_anomaly`); from the end-of-day job (ADR 0041) `auto_closed`, and `missing_clock_out` on a day it closed still open. |
| `first_in_at` / `last_out_at` | timestamp, nullable | Derived from the punches. |
| `worked_minutes` | uint | On-the-clock minutes judged by the policy: breaks excluded (but the paid part of a punched one counted, and an unpunched unpaid one deducted), clock-ins and clock-outs rounded, early minutes clipped when the policy does not count them. |
| `break_minutes` | uint | Total break time — punched, or the unpunched one the policy deducted. |
| `late_minutes` | uint | `fixed`: `first_in − scheduled_start_at`, less grace. `flexible`: against `core_start_at` instead. `hours_only`, or a policy that does not judge lateness: always 0. Clamped at 0. |
| `excused_late_minutes` | uint | The lateness grace forgave (ADR 0038) — per day, or out of a monthly allowance, which counts these down across the month. |
| `undertime_minutes` | uint | `fixed`: time clocked out before `scheduled_end_at`. `flexible`: the worse of leaving before `core_end_at` and falling below `required_minutes`. `hours_only`: `required_minutes − worked`. |
| `regular_minutes` | uint | `worked − overtime` (ADR 0038). With `overtime_minutes` a partition of the worked minutes. |
| `overtime_minutes` | uint | By the policy's basis: `daily` beyond its threshold (or `required_minutes`), `weekly` the part of the day that carries the Mon–Sun week's regular minutes past its threshold, `daily_and_weekly` both without counting a minute twice; a whole rest day or holiday when the policy says so; nothing below the minimum block. The built-in fallback is `worked − required_minutes`, clamped at 0. |
| `approved_overtime_minutes` | uint | The overtime that needs no further sign-off: all of it under a policy that does not require approval; under one that does, `min(overtime, signed_off_overtime_minutes)` — nothing until the day is signed off. |
| `night_minutes` | uint | Worked minutes inside the policy's night window, on the organisation's clock. A tag over worked minutes, not more of them. |
| `rest_day_minutes` | uint | Worked minutes on a day that was not a working day. A tag. |
| `holiday_minutes` | uint | Worked minutes on a `regular` or `special_non_working` holiday. A tag. |
| `is_manual` | boolean | True when entered/edited by HR. |
| `remarks` | text, nullable | |
| `approval_status` | string, nullable | *Needs sign-off* (ADR 0039), derived on every evaluation: `pending` while the day carries a review flag (`unapproved_overtime`, `outside_geofence`, `off_network`, `source_not_allowed`, `clock_skew`, `auto_closed`), `approved` once signed off, null otherwise. |
| `approved_by` | FK → users, nullable | Who signed the day off. |
| `approved_at` | timestamp, nullable | |
| `signed_off_overtime_minutes` | uint, nullable | The overtime the sign-off granted — the day's overtime at that moment. Read back by the evaluator, so it survives a recompute. |
| `closed_at` | timestamp, nullable | When the end-of-day job handled the day's forgotten clock-out — auto-closed it or left it flagged (ADR 0041). Set once, so it is not handled twice. |
| timestamps | | |

**Indexes:** unique `(employee_id, work_date)`; `work_date`; `status`.

## `attendance_policies`

How a company judges an attendance day (ADR 0038) — a preset, adjusted through typed
options. Configured under Company Setup → Attendance Policies; see the
[module doc](../modules/attendance-policies.md) for every setting.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | Addressed by hashid. |
| `organization_id` | FK → organizations | Tenant. Cascade on delete. |
| `name` | string | Unique per tenant among live rows (validated). |
| `description` | text, nullable | Who it is for. |
| `preset_key` | string, nullable | The preset it was made from — `ph_labor_code`, `standard_40h_week`, `flexible_no_lateness`, `shift_work` — for "reset to preset". |
| `settings` | json, nullable | Grouped typed options (`punch_windows`, `lateness`, `undertime`, `rounding`, `breaks`, `overtime`, `missing_clock_out`, `night`, `capture`), always stored complete and canonical. |
| `settings_version` | smallint | The shape of `settings`; `1`. |
| `is_default` | boolean | The company default. At most one per tenant (kept by the writer). |
| timestamps, `deleted_at` | | Archived rather than deleted; a policy something names cannot be force-deleted. |

**Index:** `(organization_id, is_default)`.

A policy is attached by `employee_schedule_assignments.attendance_policy_id`,
`work_schedules.attendance_policy_id` and `departments.attendance_policy_id` (all
nullable, null on delete) — see [scheduling tables](./scheduling-tables.md) — and by
`work_locations.attendance_policy_id`. Precedence: assignment → schedule → department →
the primary work location → company default → built-in fallback.

## `attendance_punches`

The raw punch events the summary is computed from. Each carries its capture context so a
mobile app's punches are fully auditable.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `organization_id` | FK → organizations | Tenant. |
| `attendance_record_id` | FK → attendance_records | Cascade on delete. |
| `employee_id` | FK → employees | Denormalised so history queries skip a join. |
| `type` | string | `clock_in \| clock_out \| break_start \| break_end`. |
| `punched_at` | timestamp | When the punch happened — for a punch a phone queued offline, the phone's time. |
| `device_punched_at` | timestamp, nullable | The phone's own time for a punch it queued offline (ADR 0040); null for a live punch. |
| `received_at` | timestamp, nullable | When the server received it. |
| `clock_skew_seconds` | int, nullable | The sender's clock minus the server's when it sent the punch (from `sent_at`). Beyond the policy's `max_clock_skew_minutes`, the day is flagged `clock_skew`. |
| `source` | string | `web \| mobile \| kiosk \| manual \| system` — `system` written by the end-of-day job's auto-close (ADR 0041). A punch recorded before ADR 0054 may keep `biometric`. |
| `attendance_kiosk_id` | FK → attendance_kiosks, nullable | The kiosk a `kiosk` punch was made at (ADR 0092). Null on delete; kiosks are soft-deleted, so in practice it stays. |
| `attendance_qr_station_id` | FK → attendance_qr_stations, nullable | The station whose code a `qr` punch was scanned from (ADR 0103). Null on delete; stations are soft-deleted. |
| `device_hash` | string(64), nullable | SHA-256 of the app's install id (or a browser's cookie id, on a browser `qr` punch), on `mobile` and `qr` punches: how one phone clocking in two people is seen. `$hidden`; left out of Data Export. |
| `external_id` | string(100), nullable | A phone's client id for a queued punch, so a resend is recognised (per employee). |
| `latitude` / `longitude` | decimal(10,7), nullable | GPS fix. |
| `accuracy` | decimal(8,2), nullable | Metres. |
| `work_location_id` | FK → work_locations, nullable | The nearest site of the employee's fence (null on delete). |
| `distance_meters` | uint, nullable | From that site's centre. |
| `within_geofence` | boolean, nullable | `distance − accuracy ≤ radius`. Null when not checked: no site to check against, or HR's entry. False, too, for a web or mobile punch with no position while the policy checks. A kiosk punch is placed at the kiosk's site: true at one of the person's sites (distance 0), false elsewhere or when the kiosk has no site (ADR 0092). |
| `ip_address` | string(45), nullable | The address the punch reached the server from (ADR 0119). For a QR punch, the scanning device's. Null for HR's entry and the end-of-day job. |
| `ip_network` | string(64), nullable | What office networks are matched on: the IPv4 address, or an IPv6 address's /64. Agreeing punches are counted on it. |
| `on_network` | boolean, nullable | Whether it came through an office network of one of the person's sites. Null when none of them has one; false for a punch a phone queued offline. Kept whatever the policy checks. |
| `network_location_id` | FK → work_locations, nullable | Whose office network it came through. Null on delete. |
| `photo` | string, nullable | Selfie or kiosk-camera path (private `uploads` disk; ADR 0087). |
| `note` | string, nullable | |
| `recorded_by` | FK → users, nullable | Null when the employee self-punched. |
| timestamps, `deleted_at` | | Soft-deleted when an HR edit replaces it, so the day keeps what it said before. |

**Indexes:** `(employee_id, punched_at)`; `(employee_id, external_id)`;
`(work_location_id, ip_network, received_at)` for learning from agreeing punches.

## `attendance_kiosks`

A shared device at a site where people without a phone clock in (ADR 0092). Created by
`…_create_attendance_kiosks`. Tenant-scoped; soft-deleted, so punches keep naming a
removed kiosk.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | Addressed by hashid. |
| `organization_id` | FK → organizations | Tenant. Cascade on delete. |
| `name` | string(80) | |
| `work_location_id` | FK → work_locations, nullable | Where it stands; places its punches. Null on delete. |
| `device_token_hash` | string(64), nullable, unique | SHA-256 of the secret in the paired device's cookie. Null when no device is paired. |
| `device_label` | string(120), nullable | "Chrome on Android", from the user agent at pairing. |
| `paired_at` / `last_seen_at` | timestamp, nullable | When the device paired, and was last heard from (at most once a minute). |
| `pairing_code_hash` | string(64), nullable, unique | SHA-256 of a one-time pairing code waiting to be typed. |
| `pairing_expires_at` | timestamp, nullable | 15 minutes after the code was issued. |
| `created_by` | FK → users, nullable | Null on delete. |
| timestamps, `deleted_at` | | |

**Indexes:** `(organization_id, deleted_at)`; the two hashes are unique.

## `employee_kiosk_pins`

The PIN a person clocks in with at a kiosk (ADR 0092). One per employee.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `organization_id` | FK → organizations | Tenant. Cascade on delete. |
| `employee_id` | FK → employees, unique | Cascade on delete. |
| `pin_hash` | string | Password hash (bcrypt). |
| `must_change` | boolean, default true | Still the PIN HR issued; it works only to choose one's own. |
| `failed_attempts` | smallint (tiny on SQLite), default 0 | Wrong tries in a row; the fifth locks it. |
| `locked_until` | timestamp, nullable | 15 minutes after the lock. |
| `issued_by` | FK → users, nullable | Null on delete. |
| `issued_at` | timestamp | |
| `changed_at` / `last_used_at` | timestamp, nullable | When its holder chose their own; when it last signed somebody in. |
| timestamps | | |

**Indexes:** `organization_id`; `employee_id` unique.

## `attendance_qr_stations`

A screen at a site showing a code that changes every `rotate_seconds` (ADR 0103).

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | Addressed by hashid; the hashid is in every code. |
| `organization_id` | FK → organizations | Tenant. Cascade on delete. |
| `name` | string(80) | Where the screen is. |
| `work_location_id` | FK → work_locations, nullable | The site scans are judged against. Required by the form; null on delete, which stops the station taking scans. |
| `rotate_seconds` | smallint, default 15 | 10, 15, 30 or 60. |
| `scan_mode` | string(10), default `app` | `app`: scanned with the SYNAPSE app only, shown as `synapse://qr/<code>`. `any`: any phone's camera too, shown as `<APP_URL>/q/<code>`, signing in in the browser with employee number and kiosk PIN. |
| `same_network` | boolean, default false | Scans count only from the screen's own internet connection (`last_shown_ip`; an IPv6 /64). |
| `secret` | text | 64 random characters, **encrypted** (`encrypted` cast) and `$hidden`. Codes are HMAC-signed with it; replaced by *Reset codes*. Never leaves the server; left out of Data Export. |
| `is_active` | boolean, default true | Switched off takes no scans. |
| `last_shown_at` | timestamp, nullable | The last time a screen asked for codes (every 2 minutes, a batch of the next 3); *showing* within 165 s. Written by query. |
| `last_shown_by` | FK → users, nullable | Whose screen. Null on delete. |
| `last_shown_ip` | string(45), nullable | The address the screen asked from, for `same_network`. `$hidden`; left out of Data Export. |
| `created_by` | FK → users, nullable | Null on delete. |
| timestamps, `deleted_at` | | Soft-deleted, so punches keep naming it. |

**Indexes:** (`organization_id`, `deleted_at`).

## `attendance_qr_scans`

Every scan of a real station's code, accepted or refused (ADR 0103). Written once; an
accepted scan is later linked to the punch it made.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `organization_id` | FK → organizations | Tenant. Cascade on delete. |
| `attendance_qr_station_id` | FK → attendance_qr_stations | Cascade on delete. |
| `employee_id` | FK → employees, nullable | Who scanned. Null on delete, and on a browser scan refused before anybody was identified (`wrong_pin`, `invalid`, `not_showing`). |
| `client` | string(10), default `app` | `app`, or `browser` (a phone's camera at a station whose `scan_mode` is `any`). |
| `outcome` | string(12) | `accepted` or `refused`. |
| `reason` | string(32), nullable | Why refused: `expired`, `invalid`, `not_showing`, `inactive`, `no_site`, `no_location`, `imprecise`, `mocked`, `away`, `other_network`, `shared_device`, `no_device`, `app_only`, `wrong_pin`, `punch_refused`. |
| `punch_type` | string(20), nullable | What the accepted scan punched. |
| `attendance_punch_id` | FK → attendance_punches, nullable | The punch it made. Null on delete. |
| `latitude`, `longitude` | decimal(10,7), nullable | The phone's position. |
| `accuracy` | decimal(8,2), nullable | Metres. |
| `distance_meters` | int, nullable | How far from the station's site, for `away`. |
| `mocked` | boolean, nullable | The phone said its position was simulated. |
| `device_hash` | string(64), nullable | As on punches; for a browser, the SHA-256 of the random id in its `synapse_qr_device` cookie. `$hidden`; left out of Data Export. |
| `ip` | string(45), nullable | `$hidden`; left out of Data Export. |
| `created_at` | timestamp | No `updated_at`. |

**Indexes:** (`organization_id`, `created_at`); (`attendance_qr_station_id`, `created_at`);
(`device_hash`, `created_at`).

## `work_locations`

A company's sites (ADR 0040) — each a fence punches are checked against, and a link in
the shift and policy precedence chains. See [Work Locations](../modules/work-locations.md).

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | Addressed by hashid. |
| `organization_id` | FK → organizations | Tenant. Cascade on delete. |
| `name` | string | Unique per tenant among live rows (validated). |
| `address` | string, nullable | |
| `latitude` / `longitude` | decimal(10,7) | The fence's centre. For a shape, its centroid, worked out on save. |
| `radius_meters` | uint | Default 150; 25–5000 (validated). For a shape, how far its furthest corner reaches from the centre (derived). |
| `fence_type` | string(16) | `circle` (default) or `polygon` (ADR 0079). |
| `polygon` | json, nullable | A shape's corners, `[[lat, lng], …]`, 3–50, not self-crossing, at least a 25 m square in area, within 5 km of the centre. Null for a circle. |
| `timezone` | string(64), nullable | The site's own clock (an IANA zone, ADR 0079). Null = the organisation's. The days of the people based here are judged on it. |
| `default_work_schedule_id` | FK → work_schedules, nullable | The shift for people based here, between department and organisation (null on delete). |
| `attendance_policy_id` | FK → attendance_policies, nullable | Likewise for the policy (null on delete). |
| `is_active` | boolean | Default true. An inactive site checks nothing and sits in neither chain. |
| `learn_network_from_devices` | boolean | Default true. Its kiosks and QR screens teach it its office network's address (ADR 0119). |
| `learn_network_from_punches` | boolean | Default false. Two people punching from one address inside the fence teach it. |
| timestamps, `deleted_at` | | Archived; a site any punch names cannot be force-deleted. |

**Index:** `(organization_id, is_active)`.

## `work_location_networks`

A site's office network (ADR 0119), created by
`2026_12_14_000000_create_work_location_networks`, which also added the learning
switches above and the punch's network columns.
`2026_12_14_010000_move_policy_networks_to_sites` filled it from the policies' old
`capture.web_ip_allowlist`. See [Work Locations](../modules/work-locations.md).

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `organization_id` | FK → organizations | Tenant. |
| `work_location_id` | FK → work_locations | Cascade on delete. |
| `kind` | string(10) | `address` (an IP or CIDR range, typed), `hostname` (a dynamic DNS name, typed) or `learned`. |
| `value` | string(255) | The canonical address, range or name. A learned IPv6 address is its /64. Ranges wider than /16 (IPv4) or /32 (IPv6) are refused. |
| `label` | string(120), nullable | What HR called it. |
| `learned_from` | string(12), nullable | For a learned row: `kiosk`, `qr_station` or `punches`. |
| `last_seen_at` | timestamp, nullable | When a learned address was last seen. Trusted for 72 hours after it; deleted after 30 days. |
| `created_by` | FK → users, nullable | Who typed it. Null on delete. |
| timestamps | | |

**Indexes:** unique `(work_location_id, kind, value)`; `organization_id`.

## `employee_work_locations`

Who is based where. Scoped through both of its parents.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint (PK) | |
| `employee_id` | FK → employees | Cascade on delete. |
| `work_location_id` | FK → work_locations | Cascade on delete. |
| `is_primary` | boolean | At most one per employee (kept by the writer). The primary — or an only site — is the one the precedence chains read. |
| timestamps | | |

**Indexes:** unique `(employee_id, work_location_id)`; `work_location_id`.

## Mobile auth

The token-authenticated API ([ADR 0010](../decisions/0010-attendance-and-mobile-api.md))
uses Laravel Sanctum's standard `personal_access_tokens` table (published migration). The
`User` model gains `HasApiTokens`; the web's session auth is unchanged.
