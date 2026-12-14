# Office networks

A punch can now be recognised as made at the office because it came through the
office's network. Each site has an **office network**: addresses typed in, a dynamic
DNS name, or addresses SYNAPSE learns from the site's kiosks, QR screens and agreeing
punches. A company with a fixed address, one whose address changes every few days, and
one with no IT staff can all use it. Each attendance policy chooses what shows a punch
was on site: the fence, the network, or both. With both, it also chooses whether
either one is enough. The policy's old web IP allowlist moved to the sites
(ADR 0119).

## Highlights

- **Locations → Office network (web):**
  - **Add this connection** adds the address the admin is on.
  - Addresses, ranges and dynamic DNS names can be typed in, with labels.
  - The dialog lists learned addresses with their source and when they were last seen,
    and each can be forgotten.
  - Two switches: learn from the site's kiosks and QR screens (on by default), and
    learn from people punching there (off by default).
- **Locations table:** a Network column. A banner appears when a policy checks the
  network but no site has one.
- **Attendance policy:** once punches are flagged or refused off site, **A punch is on
  site when…** has two checks, **The phone is inside a site's fence** and **It comes
  through the office network**. With both ticked, **either one is enough** or **both
  have to agree** sets how they combine. **Accept web punches only from the office
  network** replaces the address list.
- **Punching:**
  - The web clock card and the app's confirmation say whether the person is on the
    office network.
  - A refused punch says what was missing.
  - The punch timeline and the app's day detail show it for each punch.
- **Exceptions:** a new review flag, **Punched off the office network**, that puts the day to
  sign-off.

## Server

- Migrations:
  - `2026_12_14_000000_create_work_location_networks`: the `work_location_networks`
    table; `work_locations.learn_network_from_devices` / `learn_network_from_punches`;
    and `attendance_punches.ip_address`, `ip_network`, `on_network`,
    `network_location_id`, with an index for agreeing punches.
  - `2026_12_14_010000_move_policy_networks_to_sites`: copies each policy's
    `web_ip_allowlist` to its organisation's sites, sets `web_requires_network` where
    the list had addresses, and drops the old key.
- New:
  - `WorkLocationNetwork` model (`trusted()` scope: typed rows always; learned rows for
    72 hours after they were last seen).
  - `OfficeNetworks`:
    - `check()`, `status()` and `matches()`;
    - `learnFromDevice()` and `learnFromPunch()`;
    - address parsing and validation, with IPv6 matched by /64.
  - `HostResolver`, which caches DNS lookups and can be swapped out in tests.
  - `NetworkVerdict`.
- `AttendancePolicySettings`:
  - `on_site_checks`, `on_site_match` and `web_requires_network` replace
    `web_ip_allowlist`.
  - `checksLocation()`, `checksNetwork()` and `onSite()`.
- `AttendanceClock::capture()` judges the network before placing the punch:
  - it refuses a web punch off the network when the policy requires it;
  - under `block`, it refuses by the policy's on-site test, with a message naming the
    fence, the network or both;
  - it then learns from agreeing punches.
- `AttendanceCalculator` flags `off_network`. `DayResult` makes it a review flag.
  `DayCloser`'s digest names it.
- Learning: `AuthenticateKiosk` (the heartbeat) and `QrStationController::code()`.
  `QrScans` carries the scanner's address to the punch.
- `PUT /setup/locations/{location}/network`:
  - `WorkLocationController::network()`, `WorkLocationNetworkRequest`,
    `WorkLocationWorkflow::setNetwork()`;
  - activity-logged.
- `LocationsScreen` adds the networks, `networkPolicies` and `connection`.
  `WorkLocationResource` adds the networks and the learning switches.
- Punch output adds `ip_address`, `on_network` and `network_location`. The mobile
  `GET /attendance/today` adds `capture.network`, and `/attendance/me` adds `network`.
- Assistant:
  - `get_location` gives the network as counts only, never addresses.
  - Policies are listed with what they judge by.
  - A network question warns when no site has one.
  - The attendance module knows `off_network`.
- `PolicyDescription` describes the new settings.
- Data Export: **Work locations** includes `work_location_networks`. **Attendance**
  leaves out a punch's `ip_address` and `ip_network`, as it leaves out the phone's id.
- Help: **Work locations** gains "The office network". **Attendance policies**
  describes the new choices. Keywords for office network, Wi-Fi, intranet, IP address
  and dynamic DNS were added.

## Web

- `features/locations/components/location-network-dialog.tsx` (new), with the
  Network column, the menu item and the banner in `locations-manager.tsx`.
- `features/attendance-policy-config/components/policy-sections.tsx`:
  - the on-site checks and match, and the web rule;
  - `SourceCard` generalised into `CheckCard`;
  - the address list removed.
- `features/attendance/components/clock-card.tsx` (the network line),
  `punch-timeline.tsx`, `exceptions-table.tsx`, and the flag constants.

## Mobile

- `app/(tabs)/clock.tsx`: an "Office network" row in the confirmation sheet.
- `app/attendance/[date].tsx`: each punch says whether it came through the office
  network.
- `components/ui/icon.tsx` (`wifi`, `wifiSlash`) and `types/api.ts`.

## Tests

- `tests/Feature/Attendance/OfficeNetworksTest.php` (new, 36 tests) covers:
  - address parsing and ranges;
  - the any/all judgement and the web rule, fail-closed;
  - the legacy setting;
  - DNS names;
  - kiosk, QR and punch learning, and expiry;
  - the Locations endpoint, its validation and permissions;
  - the migration.
- `AttendanceCaptureTest`, `AttendancePolicyTest` and
  `AttendancePoliciesAssistantTest` were updated for the new settings.
