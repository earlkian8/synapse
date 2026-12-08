# 0117 — The phone app takes no photo

- **Status:** Accepted
- **Date:** 2026-12-09
- **Amends:** [0116 — A punch waiting on the phone can always be sent, or taken back](./0116-a-waiting-punch-can-always-be-sent-or-taken-back.md)
  (the selfie on a phone punch) and
  [0040 — Punch capture](./0040-punch-capture-geofences-device-ingestion-and-records-for-devices.md)
  (the policy's photo requirement)
- **Related:** [0103 — QR stations](./0103-qr-stations-a-changing-code-scanned-at-the-site.md);
  module docs: [Mobile app](../modules/mobile-app.md), [Attendance](../modules/attendance.md).

## Context

The app offered a selfie with every punch: optional on the Clock screen, and asked
for after a QR scan when the policy wanted one. The day detail showed it back. After
ADR 0116 the selfie was scaled down and kept safely while a punch waited, but on real
phones it still did not work reliably. A feature that fails in front of the people
using it is worse than no feature.

The server held the app to the policy: with **Take a photo of the person** on, a
phone punch or a QR punch from the app without a photo was refused. Taking the camera
out of the app alone would have refused every such punch.

## Decision

- **The app takes no photo.** The selfie row on the Clock screen's confirmation, the
  selfie step after a QR scan, and the day detail's verification photo are gone, with
  `lib/selfie.ts` and `expo-image-manipulator`. The camera is used only to read a QR
  station's code, and the permission text says so.
- **The policy's photo is asked only where a camera works:** a kiosk, and a QR code
  scanned in a browser (the phone's own camera, then the web page). A phone punch
  (`source = mobile`) and a QR punch from the app are not refused for having none.
  `QrScans::punch()` passes the ticket's `client` to the clock, and
  `AttendanceClock::assertCaptureRules()` reads it.
- **What a punch queued by an older app still carries is sent.** `attendanceApi.punch`
  keeps its `photoUri` and the queue keeps `punch-photos.ts`, so a punch waiting on a
  phone with its selfie is sent with it after the update.
- **The policy switch says where it applies:** "Take a photo of the person with every
  kiosk punch, and every QR punch scanned with the phone's camera."

## Consequences

- A company that wants a photo of everybody who punches has to use kiosks or QR
  stations scanned in a browser. A phone punch is checked by its location and, at a QR
  station, by being at the station.
- The web clock card keeps its optional selfie. Nothing changed there.
- The server still accepts and keeps a photo on `POST /api/attendance/punch` and
  `/api/attendance/qr/punch`, so the camera could come back to the app without a
  server change.
