# A punch the phone kept is no longer shown as recorded

The app showed the green check and the success buzz for a punch that never reached
SYNAPSE. Any failure that was not a refusal (no answer, a timeout, a server error, or a
Wi-Fi sign-in page answering in SYNAPSE's place) put the punch in the phone's queue,
and the queue's overlay looked the same as a recorded punch. A person could leave
thinking they had clocked in. Now a punch counts as recorded only when SYNAPSE answers
with it (ADR 0123).

## Highlights

- **Recorded:** the green check and the success buzz, as before.
- **Kept on the phone:** an amber overlay, "Clock in not sent yet", with the phone's
  time and "saved on this phone, not recorded yet", held a little longer. An error
  toast says why it was not sent and that it will be sent automatically. No success
  buzz.
- **Why it was not sent** is said plainly: SYNAPSE took too long to answer; something
  other than SYNAPSE answered, such as a Wi-Fi sign-in page (sign in in a browser, or
  switch to mobile data); SYNAPSE asked the phone to wait; or SYNAPSE failed on its
  side.
- **When a kept punch is sent later**, the app says so: "Clock in at 8:02 AM was sent
  and is recorded." with a success buzz.
- The waiting-punches card reads "1 punch not sent yet" and "Not recorded until it
  reaches SYNAPSE".

## Mobile

- `lib/api.ts`: a 2xx answer that is not JSON (a sign-in page) is an `ApiError` with
  status 0 and `NOT_SYNAPSE`; a timeout says `NO_ANSWER`.
- `features/attendance/api.ts`: `punch()` throws when the answer has no punch.
- `features/attendance/punch-queue.ts`: 408 and 429 are kept for later, like no
  answer and 5xx; each failure is described; a `sent` notice when a kept punch is
  recorded.
- `features/attendance/punch-queue-runner.tsx`: announces punches sent from the queue.
- `features/attendance/components/punch-success.tsx`: the not-sent variant.
- `features/attendance/components/queued-punches.tsx`: the wording; the runner now
  makes the success announcement.
- `app/(tabs)/clock.tsx`: the success buzz and the overlay follow whether the punch
  was recorded; the error toast for a kept punch.

## Tests

The app has no test runner. The real modules were compiled and run in a Node harness
with the network and storage stubbed: 16 cases, all passing. A punch is shown as
recorded only on SYNAPSE's answer. A sign-in page, a 2xx without a punch, no
connection, a 500, a 429, a 408 and a timeout are kept and described. A 422 is shown
and not kept. The queue keeps through a sign-in page and a 429, sends when SYNAPSE
records, and announces it once.

## Notes

- Nothing changed on the server. A punch that reaches SYNAPSE was always recorded.
- For an office network to recognise punches behind a proxy or load balancer, the
  server's `TRUSTED_PROXIES` has to be set, or every punch looks as if it came from the
  proxy (ADR 0119).
