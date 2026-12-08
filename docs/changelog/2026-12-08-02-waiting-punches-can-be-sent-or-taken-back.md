# A punch waiting on the phone can always be sent, or taken back

A punch could sit on the phone as "1 punch waiting to send", and **Send** said
"Couldn't reach SYNAPSE" every time, even while the rest of the app loaded. It held
the buttons on *Time Out*, so the person could not clock in again. Now the Clock screen
lists each waiting punch with **Remove**, and says why the last try failed. A punch
whose selfie is missing or refused goes without the selfie. Selfies are scaled down
before they are sent. On the server, a photo the storage won't take is refused instead
of being saved as a path to nothing (ADR 0116).

## Highlights

- **Remove a waiting punch** (Clock): every waiting punch is listed with its time and a
  **Remove** button. A confirmation says it will never be recorded, and warns when
  later punches may then be refused as out of order. The buttons go back to where the
  server has the day.
- **Says why it didn't send:** the phone couldn't connect, SYNAPSE took too long, or
  SYNAPSE failed on its side (with the error code). The card shows the last try's
  reason and time, and the Send toast says the same.
- **A selfie no longer holds a punch up:**
  - A waiting punch keeps its own copy of its selfie, because Android may clear the
    camera's file.
  - If the photo is gone anyway, or the server refuses the photo alone, the punch is
    sent without it, and a toast says so.
- **Smaller selfies:** scaled to 1280 px on the longest side, a few hundred kilobytes
  instead of several megabytes.

## Mobile

- `features/attendance/punch-queue.ts`: `discard()` waits for a send under way, then
  removes the punch by client id. Punches are settled by id, not position. A
  `QueueStatus` (`sending`, the last `failure`) comes through `usePunchQueueStatus()`.
  `describeFailure()` words the three kinds of failure, and adds the phone's own error
  in a development build. `deliver()` sends a punch without its photo when the photo is
  missing or `isPhotoRefusal()`. `onNotice()` replaces `onRefused()`, and also announces
  a punch sent without its selfie.
- `features/attendance/punch-photos.ts` (new): `keepPhoto()`, `photoExists()` and
  `forgetPhoto()`, all in the app's documents, and all allowed to fail.
- `features/attendance/components/queued-punches.tsx` (new): the waiting card with its
  reason line, **Send**, and the list with **Remove**.
- `lib/selfie.ts`: the photo is scaled down with `expo-image-manipulator`, loaded only
  when used, and sent as taken if the module is missing.
- `app/(tabs)/clock.tsx`: uses the new card. A punch that goes into the queue says
  why, instead of always "No connection".
- `punch-queue-runner.tsx`: toasts for both kinds of notice.
- Dependencies: `expo-image-manipulator` ~58.0.16 (new, native), `expo-file-system`
  ~58.0.16 (already in every build, now listed).

## Backend

- `App\Support\Attendance\PunchPhotos`: `store()` keeps a punch's photo, or refuses it
  on `photo` and logs a warning. `forget()` deletes it when the punch is refused.
  `MESSAGES` words a photo turned away for size or type.
- Every punch endpoint stores its photo through it: `Api\AttendanceController`,
  `Api\QrAttendanceController`, `Attendance\MyAttendanceController`,
  `Attendance\QrWebScanController` and `Kiosk\KioskDeviceController`. The app's and the
  web's endpoints now delete the photo of a refused punch, as the others already did.
- `PunchRequest`, `QrPunchRequest` and `QrWebPunchRequest` use `PunchPhotos::MESSAGES`.

## Notes

- **The app needs a new build** (dev client and EAS) to scale selfies. Until then it
  sends them as taken, and everything else in this change works.
- A punch already waiting on a phone needs nothing done. The next try sends it without
  its selfie if the photo has gone, or names the error, and it can be removed.
- The development server's PHP allows 2 MB uploads by default (`upload_max_filesize`),
  and production allows 50 MB. A selfie is now well under both.
- Tests: `tests/Feature/Attendance/PunchPhotosTest.php` (4). The mobile queue has no test
  runner; its behaviour was checked in 25 scripted scenarios against the real module.
