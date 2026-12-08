# Beta-test fixes: a faster roster, demo portraits that show, and one production setting

A beta pass across the web app turned up three things:

- the shift roster was slow to build;
- the demo company's portraits were blocked by the app's own Content Security Policy;
- the deployment guide never said to make the sign-in cookie HTTPS-only.

## Highlights

- **The roster opens about four times faster.** A week for the demo company's 392 people
  now takes about 230 ms to build, down from about 950 ms.
- **Demo portraits show again.** Seeded employees' pictures were blocked by the browser,
  so each one showed a broken image and logged a console error on every page.
- **Deployment guide:** `SESSION_SECURE_COOKIE=true` is now listed with the variables a
  production deployment sets.

## Server

- `app/Support/Attendance/ShiftResolver.php`:
  - `forMany()` builds each resolved shift once per call, keyed by schedule, date,
    source and cycle offset, and reuses it.
  - Most of a company shares a handful of schedules, so most of the 392 × 7 cells were
    the same shift built again.
  - Building the week took 678 ms before and about 120 ms now.
  - The body of `fromSchedule()` moved to `build()`, unchanged.
- `app/Http/Middleware/SecurityHeaders.php`:
  - `img-src` also allows `https://randomuser.me`, the host `OrganizationSeeder` uses
    for demo portraits.
  - People can only upload photo files and never set a URL, so only seeded demo data
    points there.

## Docs

- `docs/deployment.md`: `SESSION_SECURE_COOKIE=true` in the App row of the variables to
  set. Leave it unset only when serving plain `http://`.

## Checked and found sound

- **Pages:** every page loaded without a server error, as an owner, a staff member and a
  guest:
  - staff are refused admin pages;
  - guests are sent to sign in;
  - JSON endpoints answer 401.
- **Isolation:** another company's records answer 404.
- **Requests:**
  - a form posted without its CSRF token is refused (419);
  - sign-in locks after five failures (429), on the web and the API.
- **Mobile API:** 111 checks. Requests without a token or with a forged token answer
  401. Bad input gets 422 with messages. File paths can't climb out of their folder.
- **Headers:** CSP with a per-request nonce, `X-Frame-Options`, `nosniff`,
  `Referrer-Policy`, `Permissions-Policy`, HSTS over HTTPS, and no `X-Powered-By`.
- **Escaping:** certificate text is escaped before its markup is added, and fonts come
  from a fixed list.
- **Queries:** a median of 7 queries per page and a maximum of 57, with no query
  repeated per row.
