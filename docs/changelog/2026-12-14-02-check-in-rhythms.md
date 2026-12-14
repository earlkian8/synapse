# Check-ins at the company's own rhythm

Check-ins no longer have to be monthly. HR chooses how often people check in: every
day, week, two weeks, month or quarter. Monthly stays the default, so nothing changes
until HR changes it. Daily, weekly and two-weekly check-ins ask all six questions with
each person's first check-in of the month, and the mood alone the rest of the time,
which is one tap in the app. Daily check-ins come only on each person's working days.
Results are read by day, week, two weeks, month or quarter. Each person counts once,
however often they checked in, and the attrition model keeps reading the same monthly
team climate whatever the rhythm (ADR 0120).

## Highlights

- **Team results (HR):**
  - **Check in:** every day, every week, every two weeks, every month or every
    quarter. The change applies at once and is logged; the toast names the check-in
    now open.
  - **By day / week / two weeks / month / quarter** and the period to read. Choices
    finer than the rhythm aren't offered.
  - The five-person rule counts people, not answers. A team can show its mood with a
    dash for engagement and leaving when fewer than five gave a full check-in, and the
    page says why.
- **My check-in:**
  - The header says how often check-ins come and what this one is: "Week of 14
    December 2026", "14–27 December 2026", "October–December 2026".
  - A quick check-in is the mood and an optional note. A full one is the six
    questions; under shorter rhythms they ask about the past month.
  - On a rest day, holiday or full day of leave under a daily rhythm: **No check-in
    today**, and why.
  - **The strip** replaces *Your year*: four weeks of days, twelve weeks, six months of
    fortnights, a year of months or two years of quarters. Days off are quiet dots,
    missed ones outlines.
- **Mobile app:**
  - The Home card asks in the rhythm's words ("How's your week going?"). For a quick
    check-in, tapping a face saves it.
  - The check-in screen has the strip, the day-off state and quick check-ins.
- **Reminders:** none for daily; Monday for weekly; the first and tenth days for
  fortnightly; the 1st and 20th for monthly; the first day and the start of the last
  month for quarterly.

## Server

- Migration `2026_12_14_020000_check_in_rhythms`:
  - `organizations.check_in_rhythm` (default `monthly`);
  - `check_ins.rhythm` (default `monthly`) and `check_ins.full` (default true);
  - the five answers other than mood become nullable;
  - unique key (`employee_id`, `rhythm`, `period`).
  Rolling back deletes rows that aren't full monthly ones.
- `App\Support\CheckIns`:
  - `CheckInRhythm` (new): periods, labels, windows and spans per rhythm.
  - `CheckInWorkdays` (new): working days from the shift, the site's holidays and
    approved full-day leave.
  - `CheckInPeriod`: the current period at the organisation's rhythm.
  - `CheckInQuestions`: `QUICK`, `asked()`, `rules($full)`, and prompts that follow the
    rhythm.
  - `CheckInWorkflow`: full or quick, days off, `slots` for the strip, `entries`.
  - `CheckInResults`: windows, one person once, mood and full measures suppressed
    separately; `teamClimate` reads monthly windows with five full answers.
  - `CheckInReminders`: per rhythm.
- `CheckInResultsController`: the window and period from the query; `check_in_rhythm`
  in settings, logged as "Set check-ins to every week".
- `MobileSession`: `check_in` (`quick`, `prompt`, `rhythm`, `period_label`).
- `CheckIn`: `rhythm`, `full`; `engagement()` is null for a quick row.
- Help: *Mood check-ins*, *Check-in results* and *More in the app* rewritten;
  `HelpCenter` and `SystemGuide` entries, permission labels and the Data Export note
  updated.

## Web

- `features/check-ins/components/mood-strip.tsx` (new) replaces `mood-year.tsx`.
- `pages/check-ins/me.tsx`, `pages/check-ins/results.tsx`, `check-in-flow.tsx`,
  `mood-charts.tsx`, `department-results.tsx`, `pulse-card.tsx`, `who-sees-this.tsx`,
  `types.ts`, `routes.ts`, `constants.ts`.

## Mobile

- `features/check-ins/components/mood-strip.tsx` (new) replaces `mood-year.tsx`.
- `app/check-in/index.tsx`, `app/check-in/answer.tsx`, `app/(tabs)/index.tsx` (the
  Home card and one-tap quick check-ins), `features/check-ins/api.ts`,
  `features/check-ins/meta.ts`, `types/api.ts`.

## Tests

- `tests/Feature/CheckIns/CheckInRhythmsTest.php` (new, 18 tests) covers:
  - periods and labels for each rhythm, and the month a week belongs to;
  - setting the rhythm, its log and its permission;
  - full and quick check-ins, changing one, and changing the rhythm mid-month;
  - the quarterly questions only with a full check-in;
  - days off under a daily rhythm, and the daily strip;
  - results by window, each person once, and separate suppression and pooling;
  - `teamClimate` at a weekly rhythm;
  - reminders per rhythm;
  - the session's `check_in` and a one-tap quick save.
- `CheckInsTest` updated for the new log wording.
