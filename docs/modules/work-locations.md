# Work Locations

**Where the company's people work.** Each site is a place on a map with a **fence** a
punch is checked against: a circle around a point, or a shape drawn corner by corner. A
site has an **office network** a punch can be recognised by, and can give the people
based there a default schedule and attendance policy, and keep its own clock. The *why*
is [ADR 0040](../decisions/0040-punch-capture-geofences-device-ingestion-and-records-for-devices.md),
[ADR 0079](../decisions/0079-shape-fences-and-a-clock-per-site.md) and
[ADR 0119](../decisions/0119-office-networks-show-a-punch-was-on-site.md); this is the
*how*. Everything is tenant-scoped (ADR 0005).

> Status: **Active** · Route prefix: `/setup/locations`
> Sidebar: Company Setup → Locations (gated by `setup.locations.view`)

## Surfaces

- **Company Setup → Locations**: a map of every active site, each fence drawn and
  labelled (the labels stay on up to twelve sites), above a **table**: site and address,
  fence (*150 m circle* or *Shape · 6 corners · about 4,200 m²*), clock (*Company* or
  the site's zone), **network** (the trusted addresses, names and learned ones, such as *2 addresses · 1 learned*; *Learning* while a site that learns has none yet), people based
  there, the schedule and policy it gives them, and a menu. Archived sites are listed
  apart, with restore and permanent delete.
  - When an attendance policy checks where people punch but there is no active site,
    the page names those policies and warns that nothing is being checked yet.
  - When a policy checks the office network (or requires it for web punches) but no
    active site has a trusted network, an amber banner names those policies.
- **The location form** (a centred modal):
  - **Search for an address** (OpenStreetMap's Nominatim), **Use my location** (the
    browser's position), or click the map. The pin can be dragged. Latitude and
    longitude can also be typed.
  - **Circle** or **Draw a shape**:
    - a circle has a **radius slider** from 25 m to 5 km (default 150 m), drawn live on
      the map. The map fits the fence the first time it is placed;
    - a shape is drawn by clicking its corners (3 to 50). Corners can be dragged, the
      last one undone, or all cleared. Edges that cross, a shape smaller than a 25 m
      square, or one reaching over 5 km from its centre are refused.
  - **Keeps its own clock**: off uses the company's time zone; on picks one. The days
    of the people based here are judged on it.
  - Name (unique among live sites), address, **default schedule**, **attendance
    policy**, and active.
- **Office network** (menu): a dialog (`location-network-dialog.tsx`) with
  - **This connection**: the address the admin's browser reaches SYNAPSE from, which
    site's network it already is (if any), and **Add this connection**. A local
    address (10.x, 192.168.x, …) gets a warning: SYNAPSE runs inside the office
    network, or `TRUSTED_PROXIES` is not set.
  - **Addresses and names**: up to 50 rows, each an IP address, a CIDR range (/16 or
    narrower for IPv4, /32 or narrower for IPv6) or a dynamic DNS name, with an
    optional label. A name shows what it resolves to now.
  - **Learned**: addresses picked up by the site's devices or agreeing punches, with
    where they came from, when they were last seen, and whether they are still trusted.
    Each can be marked **Forget**.
  - Two switches: **Learn from this site's kiosks and QR screens** (default on) and
    **Learn from people punching here** (default off).
  - **Save** is `PUT /setup/locations/{location}/network`
    (`setup.locations.network`, `setup.locations.manage`). The flash says punches
    already made keep how they were judged.
- **People based here**: a dialog listing everybody (search by name or number, filter
  by department), with a check to base them here and a star to make it their
  **primary** site. A person has at most one primary site; starring one here clears it
  elsewhere.

The map is Leaflet on OpenStreetMap tiles. The Content-Security-Policy allows exactly
`https://tile.openstreetmap.org` (images) and `https://nominatim.openstreetmap.org`
(connections). In dark mode the tiles are dimmed with a CSS filter; the fences keep
their colour.

## Data model

- **`work_locations`**: `name`, `address`, `latitude` / `longitude` (`decimal(10,7)`),
  `radius_meters`, `default_work_schedule_id`, `attendance_policy_id`, `is_active`, soft
  deletes; addressed by hashid. ADR 0079 adds `fence_type` (`circle` / `polygon`),
  `polygon` (JSON corners) and `timezone` (null = the organisation's). For a shape the
  server stores its centroid in `latitude` / `longitude` and its reach in
  `radius_meters`.
  ADR 0119 adds `learn_network_from_devices` (default true) and
  `learn_network_from_punches` (default false).
- **`work_location_networks`** (ADR 0119): a site's office network, one row per
  `address`, `hostname` or `learned` value, unique per site and kind. A learned row
  keeps `learned_from` (`kiosk`, `qr_station`, `punches`) and `last_seen_at`; it is
  trusted for 72 hours after that (`WorkLocationNetwork::scopeTrusted()`).
- **`employee_work_locations`**: employee ↔ location, with `is_primary`.
- Punches name the nearest site (`attendance_punches.work_location_id`), and the site
  whose network they came through (`network_location_id`).

See [attendance tables](../database/attendance-tables.md).

## How it is used

- **The fence a person is checked against** (`WorkLocation::fenceFor()`) is the active
  sites they are based at, or every active site when they are based nowhere. A company
  with one office draws it and is done.
- **`GeofenceCheck`** picks the nearest site. `GeofenceCheck::measure()` gives the
  distance to a fence: for a circle, the haversine distance from its centre less the
  radius; for a shape (`FenceGeometry`), 0 inside it, otherwise the distance to its
  nearest edge. A punch is inside when `distance − accuracy ≤ 0`. The nearest site, the distance and the verdict
  are stored on the punch, so a later change to a fence never rewrites where a punch
  was.
- **Only located sources are checked**: web and mobile. HR's entry is placed nowhere.
- **The office network** (`App\Support\Attendance\OfficeNetworks`, ADR 0119).
  `check()` looks for the punch's address among the trusted networks of the same sites
  as the fence. It gives null when none of them has a network, so there is nothing to
  check. IPv6 is compared by /64 and IPv4-mapped IPv6 is unwrapped. A hostname is
  resolved by `HostResolver` (cached 5 minutes, 1 minute after a failure). The punch
  keeps `ip_address`, `ip_network`, `on_network` and `network_location_id`. A punch a
  phone queued offline is never on the network.
- **Learning** (`OfficeNetworks::learnFromDevice()` / `learnFromPunch()`):
  - A kiosk's heartbeat (`AuthenticateKiosk`) and a live QR screen's code fetch
    (`QrStationController::code()`) learn their site's address, if the site learns
    from devices.
  - A punch teaches its site the address when two different people have punched from
    it within 24 hours, each live, inside the fence and accurate to 50 m, if the site
    learns from punches.
  - Only public addresses are learned. A seen-again write happens at most every 5
    minutes. Rows unseen for 30 days are deleted. An address already covered by a
    typed one is not learned. A new learned address is activity-logged.
- **What the verdicts do is the attendance policy's call**: `capture.geofence` (off,
  flag, block) for the mode, `capture.on_site_checks` (location, network) and
  `capture.on_site_match` (any, all) for what counts as on site, and
  `capture.web_requires_network` for web punches. See
  [Attendance Policies](./attendance-policies.md#settings).
- **Default schedule and policy.** A site is a link in both precedence chains, between
  the department and the organisation:
  *roster → assignment → employee → department → **location** → organisation →
  fallback*. The site used is the person's primary, or their only one
  (`WorkLocation::primaryFor()`). The roster and the day modal name it as the source.
- **Their clock.** That same base site's `timezone` is the clock a person's days are
  judged on (`WorkLocation::timezoneFor()`): shift times, lateness, the work date at
  midnight. `DayRules` (version 4) snapshots it, and every screen shows a day's times on
  it. See [Attendance](./attendance.md).
- **Their local holidays.** A holiday kept only at some sites applies to the people
  based there ([ADR 0078](../decisions/0078-holidays-that-move-and-holidays-kept-at-some-sites.md)).

## Archiving and deleting

- **Archive** stops checking punches against the site and takes it out of both chains.
  Punches keep naming it.
- **Delete permanently** is refused while any punch names the site. It stays archived,
  so the day modal can still say where those punches were.
- Changing or archiving a site queues **no** recompute (ADR 0041). A punch was judged
  where it was made.

## The assistant

`App\Services\Assistant\Modules\LocationsModule`
([ADR 0055](../decisions/0055-assistant-locations-leave-and-award-types-and-performance-framework.md)).
Every write goes through **`App\Support\Setup\WorkLocationWorkflow`**, which the
Locations screen uses too (`WorkLocationException` for the kept-for-its-punches refusal),
against `WorkLocationRequest::rulesFor()`.

- **Reads** (`setup.locations.view`):
  - `find_locations`: the sites, or — given an employee, which also needs
    `employees.view`, checked first — where somebody is based;
  - `get_location`: the fence (circle or shape), its clock, who is based there (primary
    marked), the default schedule and policy, its office network as counts (addresses,
    names, learned, and whether it learns — never an address), and the last 30 days'
    punches placed nearest it, how many were outside and how many came through its
    network.
- **Writes** (`setup.locations.manage`):
  - `base_at_location` (optionally as the primary site, which clears it elsewhere) and
    `unbase_from_location`, at most 25 people at a time;
  - `restore_location`;
  - **`update_location` and `archive_location` always wait for Confirm.** The card says
    how many are based there and how many have it as their primary site.
    `update_location` sets or clears the site's clock (`timezone`, `clear_timezone`); a
    shape's radius is refused, since it is redrawn on the map.
- **Never in chat:** creating a site, moving its pin and drawing a shape (no tool
  declares a coordinate: a guessed point could refuse everybody's punches under a blocking policy),
  setting its office network (likewise: a wrong address could refuse every punch),
  and permanent deletion.
- **Retrieval:** "what sites do we have?" carries the sites, the policies that check
  fences (and what they judge by), and a warning when a policy checks a fence nobody
  drew. A question about the office network or Wi-Fi also warns when a policy checks
  the network and no active site has one.

## Permissions

`setup.locations.view` (the page) and `setup.locations.manage` (create, edit, people,
office network, archive, restore, delete). Every change is activity-logged under `company-setup`.

## Not done yet

- More than one shape for a site, or a shape with a hole.
- A person's clock follows their base site, not where they punched.
- The phone's Wi-Fi name (SSID) is not checked; only the address a punch arrives from
  (ADR 0119).
