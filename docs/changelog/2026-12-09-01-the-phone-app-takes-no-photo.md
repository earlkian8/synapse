# The phone app takes no photo

The selfie is gone from the mobile app. It was optional, but on real phones it still
did not work reliably. The Clock screen confirms a punch with the location only, a QR
scan records the punch straight away, and a day's detail no longer shows a
verification photo. Because the app takes no photo, the server no longer asks it for
one, even where the attendance policy wants a photo (ADR 0117).

## Highlights

- **Clock (mobile):** the confirmation sheet shows the location and the confirm
  button, with no "Verification selfie" row.
- **QR scan (mobile):** no "Take selfie" step after a scan, whatever the policy.
- **Day detail (mobile):** no "Verification photo" section.
- **Policy (web):** **Take a photo of the person** now applies to kiosk punches and QR
  codes scanned with the phone's camera, where a photo can be taken. The switch says
  so.

## Mobile

- `app/(tabs)/clock.tsx`: the selfie row, its state and `captureSelfie` are removed.
- `app/attendance/scan.tsx`: the `selfie` phase and its panel are removed; a scan
  goes straight to the punch.
- `app/attendance/[date].tsx`: the verification photo section is removed.
- `features/attendance/api.ts`: `qrPunch(ticket, type)` sends JSON, with no photo.
  `punch()` keeps `photoUri` for punches an older version queued with a selfie.
- `features/attendance/components/queued-punches.tsx`: no "· with selfie" on a row.
- `lib/selfie.ts` deleted; `expo-image-manipulator` uninstalled.
- `app.json`: the camera permission says it is for the QR code only.

## Server

- `AttendanceClock::assertCaptureRules()`: the policy's photo is required only of a
  QR punch scanned in a browser (and, as before, of a kiosk punch). A phone punch and
  a QR punch from the app are not refused for having none.
- `QrScans::punch()` passes the ticket's `client` (`app` or `browser`) to the clock.
- The attendance policy switch reads "Take a photo of the person with every kiosk
  punch, and every QR punch scanned with the phone's camera."
- Help: the mobile clock, web clock and QR articles no longer promise a selfie in the
  app.

## Tests

- `AttendanceCaptureTest`: a phone punch needs no selfie, even where the policy asks
  for one.
- `QrStationsTest`: a QR punch from the app needs no photo, even where the policy asks
  for one. `QrBrowserScansTest` still refuses a browser scan without one.
