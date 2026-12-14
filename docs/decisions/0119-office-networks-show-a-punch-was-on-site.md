# 0119 — Office networks show a punch was on site

- **Status:** Accepted
- **Date:** 2026-12-14
- **Amends:** [0040 — Punch capture](./0040-punch-capture-geofences-device-ingestion-and-records-for-devices.md)
  (the policy's `web_ip_allowlist`, and the fence as the only proof of being on site)
- **Related:** [0079 — Shape fences and a clock per site](./0079-shape-fences-and-a-clock-per-site.md),
  [0092 — Kiosks](./0092-kiosks-for-people-without-a-phone-a-paired-device-and-a-pin-of-their-own.md),
  [0103 — QR stations](./0103-qr-stations-a-changing-code-scanned-at-the-site.md);
  module docs: [Work Locations](../modules/work-locations.md),
  [Attendance Policies](../modules/attendance-policies.md), [Attendance](../modules/attendance.md).

## Context

A panel asked for "intranet location for attendance": accept a punch as made at the
office because it came through the office's network. Every phone and laptop behind an
office router reaches the server from the same public address, so the address a punch
arrives from says which network it was made on.

Until now the fence was the only proof of being on site. GPS is weak indoors and
absent on most laptops, so a person at their desk could be judged "outside". The one
network check, the policy's `web_ip_allowlist`, applied to web punches only. It lived
on the policy, not the site, and it needed a fixed address typed in by hand.

SYNAPSE has to work for any company. Many have no IT staff and no fixed address: their
provider changes it every few days. A design that needs a fixed address would leave
those companies out.

## Decision

- **A site has an office network** (`work_location_networks`). There are three kinds:
  - `address`: an IP address or CIDR range typed in. A range wider than /16 (IPv4) or
    /32 (IPv6) is refused because it would cover far more than one office.
  - `hostname`: a dynamic DNS name, resolved by `HostResolver` (cached 5 minutes, or
    1 minute after a failure).
  - `learned`: an address SYNAPSE picked up by itself.
  Up to 50 addresses and names per site. A learned IPv6 address is kept as its /64.
- **Learning follows a dynamic address:**
  - **From the site's devices** (`learn_network_from_devices`, on by default). A
    kiosk (in `AuthenticateKiosk`, on its once-a-minute heartbeat) and a QR screen
    (each code it fetches while live) are fixed to the site. The address they reach
    the server from is the office's.
  - **From agreeing punches** (`learn_network_from_punches`, off by default). An
    address is learned once two different people punch from it within 24 hours. Each
    punch must be live, inside the fence and accurate to 50 m. One person alone
    cannot teach the site their home address.
  - Only public addresses are learned. A learned address is trusted for 72 hours after
    it was last seen and deleted after 30 days. Seen-again writes are throttled to one
    every 5 minutes. A newly learned address is written to the activity log. HR can
    forget one.
- **The policy says what shows a punch was on site.**
  `capture.geofence` (off/flag/block) stays the mode. New settings:
  - `capture.on_site_checks` (`location`, `network`; default `location`, so existing
    policies behave as before).
  - `capture.on_site_match` (`any` default, `all`).
  `AttendancePolicySettings::onSite()` skips a check that can't be applied: no fence,
  or no network set up for the person's sites. Under `block`, a punch that fails is
  refused, and the message names what was missing.
- **The web rule moves to the site.** `capture.web_ip_allowlist` is replaced by
  `capture.web_requires_network`: web punches only from one of the person's sites'
  office networks. The rule fails closed: with no network set up, a web punch is
  refused with a message saying so. The migration
  `2026_12_14_010000_move_policy_networks_to_sites` copies every policy's allowlist to
  every site of its organisation as `address` rows, sets `web_requires_network` where
  the list was non-empty, and drops the old key. No rule gets looser. A policy saved
  with the old key and no new one still reads as requiring the network.
- **Every punch records its network**, whatever the policy: `ip_address`, `ip_network`
  (the /64 or the address), `on_network` (null when no site has a network), and
  `network_location_id`. A punch a phone queued offline is never on the network,
  since it was sent from wherever the phone next got a connection.
- **A new review flag, `off_network`**, set on a day whose punch fails the policy's
  on-site test because of the network. It puts the day to sign-off like
  `outside_geofence`.
- **What people see:**
  - The web clock card and the app's confirmation sheet say whether the person is on
    the office network.
  - The punch timeline shows it for each punch.
  - **Locations → Office network** shows the address the admin's own browser is on,
    with **Add this connection**.
  - The assistant reports counts, never addresses.
- **No Wi-Fi name (SSID) check.** It would need a native module and a new app build.
  Any app can fake an SSID, so it would add little.

## Consequences

- A company with a fixed address types it once. One with a dynamic address and a
  kiosk or QR screen on site needs to do nothing else. One with neither can switch on
  learning from punches, or point a dynamic DNS name at its router.
- A VPN or a phone on mobile data is off the network. With `any`, a good GPS fix still
  shows the person on site; with `all`, it does not.
- Behind a proxy or load balancer, `TRUSTED_PROXIES` must be set or every punch shows
  the proxy's address. The Office network dialog warns when it sees a local address.
- When a dynamic address changes, a learned address keeps matching for up to 72 hours.
  The office's previous address could be handed to another customer of the same
  provider in that time. That is the price of not needing IT, and the reason the
  network is one check among the policy's options rather than the only one.
- Changing a site's network never re-judges punches already made. Each punch keeps
  its verdict.
