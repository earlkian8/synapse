# 0116 — A punch waiting on the phone can always be sent, or taken back

- **Status:** Accepted
- **Date:** 2026-12-08
- **Builds on:** [0040 — Punch capture: geofences, device ingestion, and records-for-devices](./0040-punch-capture-geofences-device-ingestion-and-records-for-devices.md)
  (the offline queue)
- **Related:** [0103 — QR stations](./0103-qr-stations-a-changing-code-scanned-at-the-site.md)
  (the other punch endpoints that store a photo); module docs:
  [Mobile app](../modules/mobile-app.md), [Attendance](../modules/attendance.md).

## Context

A punch sat on a phone as "1 punch waiting to send", on development and production
alike. **Send** answered "Couldn't reach SYNAPSE" every time, though every other
screen loaded. The queue had four flaws, and together they trapped the person:

- **One message for three failures.** The queue treated a request that never left the
  phone, a timeout and any 5xx answer the same way. All three were "offline", and all
  three said "Couldn't reach SYNAPSE". Nobody could tell which had happened.
- **A selfie could hold the punch for ever.** The queue kept only the path of the
  camera's file, and that file is in the app's cache, which Android empties when it is
  short of room. React Native can't build the upload when the file has gone. That fails
  on the phone as "Network request failed", which counts as offline, so the punch was
  retried for good.
- **The selfie was the phone camera's full photo,** several megabytes at quality 0.5.
  That is over a PHP default of 2 MB (the development server here). It is also slow on
  a weak signal, where the 60-second deadline expires and counts as offline. Above
  `upload_max_filesize`, Laravel's answer was only "The photo failed to upload."
- **Nothing could be taken back.** The buttons follow the queue, so a stuck
  *Time In* left the person offered *Time Out*, and they could not clock in again.

On the server, the uploads disk does not throw. A bucket that refused the photo made
`store()` return `false`, and the punch was saved with the photo path "0". That met a
selfie requirement with a photo that does not exist.

## Decision

**A waiting punch is never stuck: it goes without its selfie rather than not at all,
the person is told why the last try failed, and any waiting punch can be removed.**

- **Every waiting punch is listed with a Remove action.** It asks first, and says the
  punch will never be recorded, so the person can punch again or ask HR to correct the
  day. It warns when later waiting punches may then be refused as out of order. A
  removal waits for a send under way, because that send may be carrying this punch. If
  the punch went meanwhile, the person is told. The queue removes punches by client id,
  never by position.
- **The card says why the last try failed:** the phone couldn't connect, SYNAPSE took
  too long, or SYNAPSE failed on its side, with the code. A development build adds what
  the phone reported. A 5xx is still retried: it may be a deploy, and the person can now
  see it and remove the punch.
- **A queued punch keeps its own copy of its selfie** in the app's documents. The copy
  is deleted once the punch is sent, refused or removed.
- **A queued punch goes without its selfie** when the photo has gone from the phone, or
  when the server refuses the photo alone (a 422 whose only error is on `photo`). A toast
  says it was recorded without its selfie, and why. A policy that requires a selfie
  still refuses it, and the person hears that like any refusal. A punch made with the
  person at the phone does not do this: they are shown the error and can retake.
- **The selfie is scaled to 1280 px** on its longest side, at JPEG quality 0.7, using
  `expo-image-manipulator`. That is a few hundred kilobytes. An app built before the
  module was added has no native half, and sends the photo as taken.
- **On the server, `PunchPhotos::store()`** keeps every punch photo: the app's, the
  web's, a kiosk's and a QR station's. A photo the storage won't take is refused on
  `photo` and logged, never written as "0". `PunchPhotos::MESSAGES` words what the three
  punch requests refuse ("It may be too large"). Every punch endpoint now deletes the
  photo of a refused punch; before, the app's and the web's left it behind.

## Consequences

- **A punch can be recorded without the selfie it was made with.** The time matters
  more than the picture, and the day already shows HR a punch with no photo. A company
  that must have one sets `selfie_required`, and the punch is then refused instead.
- **A removed punch is gone.** It is never sent, and nothing on the server shows it
  existed. Putting the time back is a correction request, as for any missing punch.
- **The app needs a new build** to shrink photos, because `expo-image-manipulator` is
  native. `expo-file-system` was already in every build as a dependency of `expo`. It
  is now listed in `package.json`, so the queue's import is not a transitive one.
- **The cause on the reporting phone is not proven.** The two failures that never
  reached the server, a missing photo and a slow upload, are both removed by this
  change. Whatever else it was, the card now names it.
