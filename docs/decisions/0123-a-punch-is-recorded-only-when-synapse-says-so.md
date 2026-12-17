# 0123 — A punch is recorded only when SYNAPSE says so

- **Status:** Accepted
- **Date:** 2026-12-17
- **Amends:** [0040 — Punch capture](./0040-punch-capture-geofences-device-ingestion-and-records-for-devices.md)
  (the offline queue) and [0116 — A waiting punch can always be sent or taken back](./0116-a-waiting-punch-can-always-be-sent-or-taken-back.md)
- **Related:** [0119 — Office networks show a punch was on site](./0119-office-networks-show-a-punch-was-on-site.md);
  module doc: [Mobile app](../modules/mobile-app.md).

## Context

A person punched in the app while on the office Wi-Fi. The app played its success
animation, but no punch reached SYNAPSE.

The app keeps a punch it could not send and sends it later (ADR 0040). It decided the
punch "could not be sent" whenever the answer was not a clean refusal: no connection, a
timeout or a server error. It then showed the same green check as a recorded punch,
with only "saved" in place of "recorded" in the caption. In a hurry, at the door, that
reads as success.

An office network makes the unsent case common:

- A Wi-Fi with a sign-in page, or an office proxy, answers the request itself. Its
  page arrived with a success status but was not SYNAPSE's JSON. The app failed to
  read it, treated the punch as offline, and showed the check.
- A rate limit (429) or a request timeout (408) was treated as a refusal, so a queued
  punch that hit one was dropped.
- A punch sent later from the queue went silently. Nothing told the person it had
  finally been recorded, so they could not tell a sent punch from a lost one.

## Decision

- **Recorded means SYNAPSE answered with the day it recorded the punch on.** Any other
  answer is not proof, including a success status with a page or with JSON that is not
  SYNAPSE's punch reply. The punch is kept and sent again, and its own id makes a
  second send record it once.
- **An unsent punch never looks like a success.** The punch moment has two outcomes:
  - **Recorded:** the check in the punch's colour, the spring, the success haptic.
  - **Not sent yet:** the warning colour, the offline mark, no spring, no success
    haptic. It reads "*Clock in* not sent yet", with "saved on this phone, not
    recorded yet" under it, and stays up longer. An error toast says why it did not
    go and that it will be sent automatically.
- **The reason is named.** "Something other than SYNAPSE answered, such as a Wi-Fi
  sign-in page" (with what to do), "SYNAPSE took too long to answer", "The phone
  couldn't connect", "SYNAPSE ran into a problem on its side", "SYNAPSE asked the phone
  to wait a moment".
- **A 429 or a 408 is retried, not refused.** They say "not now", not "no".
- **A punch that goes later is announced.** Whoever sends it (the background sender or
  the Send button), the person hears "*Clock in* at 8:02 AM was sent and is recorded."
- **The waiting card says it plainly:** "1 punch not sent yet. Not recorded until it
  reaches SYNAPSE."

## Consequences

- People can tell a recorded punch from a kept one at a glance, so a punch made on a
  Wi-Fi that blocks SYNAPSE is noticed at the door, not at payroll.
- A success status that is not SYNAPSE's reply now keeps the punch, even in the rare
  case where SYNAPSE did record it and something on the way rewrote the answer. The
  resend returns the punch already recorded (by its id), so nothing is recorded twice.
- The server is unchanged. A refusal (outside the fence, off the office network under a
  blocking policy) is still an error the person reads, never queued.
- Behind a proxy, `TRUSTED_PROXIES` must still be set for the office network to be
  recognised (ADR 0119). This decision does not change that.
