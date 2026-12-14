# Check-ins

Every employee says how work is going, as often as the company chooses: every day,
week, two weeks, month or quarter (the **rhythm**,
[ADR 0120](../decisions/0120-check-ins-come-at-the-companys-own-rhythm.md)). A **full**
check-in is six quick questions: mood, job satisfaction, engagement (UWES-3) and how
often they have considered leaving. A **quick** one is the mood alone. Answers are
**confidential**: nobody at the company reads one person's; HR and department heads see
results for groups of five or more people. Data model is ERD §9 ([check-ins
tables](../database/check-ins-tables.md)); everything is tenant-scoped (ADR 0005). See
[ADR 0102](../decisions/0102-confidential-mood-check-ins-and-what-only-your-records-hold.md).

Once a quarter the check-in also asks **the quarterly questions**: eight questions about
how the job feels, which the attrition model reads. They are **not confidential**, the
person is told so first, and every one can be skipped
([ADR 0115](../decisions/0115-attrition-reads-how-people-say-the-job-feels.md); see
[below](#the-quarterly-questions)).

> Status: **Active** · Route prefix: `/check-ins` · API: `/api/check-ins`
> Sidebar: Workforce → Check-ins (shown with `check-ins.view` **or** `check-ins.respond`;
> `/check-ins` sends viewers to Team results and everyone else to My check-in)
> Mobile: Services → How you're doing → Check-in, and a Home card while one waits

## Surfaces

The pages share a section control (`CheckInsNav` on `ModuleNav`): **My check-in** for
`check-ins.respond` ‖ **Team results** for `check-ins.view`.

- **`/check-ins/me`**: this period's check-in (the day, week, two weeks, month or
  quarter), one question at a time, beside a drawn face that wears the mood answer (and
  only that answer). Choosing moves on; number keys answer; the last step reads every
  answer back, with a private note (encrypted, owner only), before **Save check-in**.
  Once answered, the period as it was told, with **Change my answers** until it ends. On
  a day a daily rhythm asks nothing (rest day, holiday, full day of leave), **No
  check-in today** and why. Below, the **strip** (`MoodStrip`): the person's recent
  periods as faces, oldest first: four weeks of days under weekday initials, twelve
  weeks, six months of fortnights, a year of months or two years of quarters. A missed
  period is an outline, a day off or a period still to come a quiet dot; choosing a face
  shows that check-in (a quick one says the other questions come with the month's first).
  Beside it, this quarter's questions (answered, put off or waiting) and *Who sees your
  check-in*, which gains a row saying the quarterly questions are different.
- **`/check-ins/results`**: **By {day | week | two weeks | month | quarter}** and the
  period within it; tiles for answered (people, of active employees), mood (1–5),
  engagement (0–6) and the share who often or always think of leaving; the **mood
  trend** as 100% stacked columns (an outlined period had fewer than five people);
  three small single-scale line charts (satisfaction, engagement, often think of
  leaving); **by team**, sorted by name, with a dash where a team's mood is shown but
  its full measures are not. HR with `check-ins.manage` has **Check in** (the rhythm),
  the **Check-ins** on/off switch, and a **Quarterly questions** switch (off while
  check-ins are off).
- **Mobile**: `app/check-in/index.tsx` (this period on the hero card, or the day off;
  the strip of faces, `features/check-ins/components/mood-strip.tsx`; a check-in's
  answers; who sees it) and `app/check-in/answer.tsx` (the asked questions as a modal,
  one per page, then the quarterly gate and questions when asked, then the read-back and
  note). Home shows five faces under the session's `check_in.prompt` while a check-in
  waits (`check_in_due`). For a full check-in, tapping one opens the questions with
  that mood chosen; for a quick one (`check_in.quick`), the tap saves it.

## How it works

`App\Support\CheckIns`:

- `CheckInRhythm`: the five rhythms and their periods: start, end, next, previous,
  recent, labels ("Week of 14 December 2026", "14–27 December 2026", "October–December
  2026"), and which result windows each allows. A fortnight is counted from Monday
  2024-01-01, so every company's fortnights line up; a week starts on Monday.
- `CheckInQuestions`: the six questions, their scales and validation, defined once for
  the web, the app and the request (`CheckInRequest`). `asked($rhythm, $full)` is all
  six or `QUICK` (the mood); `rules($full)` requires the asked ones and lets the rest be
  null. The prompts follow the rhythm ("How have you felt at work this week?"); the
  engagement and leaving items always ask about the past month when the rhythm is
  shorter, the span they were validated over.
- `CheckInPeriod`: today on the organisation's clock (`OrganizationClock`), and the
  current period at the organisation's rhythm, named by its first day.
- `CheckInWorkdays`: whether a date is one of the person's working days: their shift
  (`ShiftResolver`, Monday–Friday when none resolves), the holidays of their site
  (`HolidayCalendar`), and approved full-day leave. A half day still asks.
- `CheckInWorkflow`: `submit` (one row per employee, rhythm and period; answering again
  changes it; refused when check-ins are off, the person isn't currently employed, or
  a daily rhythm's today is a day off), `asksEverything` (monthly and quarterly always;
  shorter rhythms when the person has no full check-in yet this month, or the one being
  changed is full), `overview` (what the person sees, including `slots` for the strip)
  and `due`. Not activity-logged.
- `CheckInResults`: `period($start, $window)` (company, departments and the pooled
  "Other teams"), `trend($through, $window)` and `teamClimate` (each department's latest
  shown **monthly** result in the last three months, needing five full answers). Each
  person counts once per window: their check-ins in it are averaged, the full measures
  over their full check-ins only. A group is shown only with `MIN_GROUP` = 5 people.
  Mood and the full measures are suppressed separately: hidden departments are pooled,
  and the smallest shown one joins a pool still under five, so no hidden group is a
  difference of shown ones.
- `CheckInReminders` and `check-ins:remind` (daily 09:00): when a period opens, "Your
  {period} check-in is open"; partway through, a reminder to whoever hasn't answered.
  Daily: none. Weekly: Monday. Fortnightly: day 1 and day 10. Monthly: the 1st and the
  20th. Quarterly: day 1 and the first of its last month.

## Rhythms

`organizations.check_in_rhythm` (`daily`, `weekly`, `fortnightly`, `monthly` (default),
`quarterly`) is set on Team results and logged. The new rhythm applies at once; rows
keep the rhythm and period they were given in (`check_ins.rhythm`), so a change never
rewrites history and results read across it, each person counting once.

| Rhythm | Full check-in | Strip | Result windows |
| --- | --- | --- | --- |
| Daily (working days) | First of each month | 4 weeks | Day, week, month, quarter |
| Weekly | First of each month | 12 weeks | Week, month, quarter |
| Fortnightly | First of each month | 6 months | Two weeks, month, quarter |
| Monthly | Every one | 12 months | Month, quarter |
| Quarterly | Every one | 2 years | Quarter |

So engagement, satisfaction and leaving are measured about monthly whatever the rhythm,
which keeps the attrition model's team climate comparable between companies, and a
frequent rhythm adds the mood between, which costs a person one tap.

The session's `check_in` (`quick`, `prompt`, `rhythm`, `period_label`) tells the app
what to ask. Old apps keep working: `overview` still carries `history` (full check-ins)
and `months`, and a quick save from an app that sends all six stores the mood only.

## The quarterly questions

Once a quarter, after the six questions of a full check-in, a gate page shows the purpose and the notice
(`CheckInPulseQuestions::PURPOSE`, `::NOTICE`): unlike the check-in answers, these go
into the person's attrition-risk reading, and HR sees the answers that moved it. It
offers **Answer them** or **Not this quarter**. Their steps are drawn open, not solid,
after an eye in the progress bar, and the footer swaps the lock for an eye. Each
question has **Skip this one**; number keys choose an answer by its position. The
read-back lists them, each with *Change*, or says they were put off.

| Key | Question (the survey's, as asked) | Answers (code 0, 1, 2) |
| --- | --- | --- |
| `job_security` | Do you feel job security and job stability here? | No, Yes |
| `work_life_balance` | How easy is it to balance your work life and your personal life? | Difficult, Medium, Easy |
| `exhaustion` | Have you been feeling psychological exhaustion, or mental or emotional fatigue, from constant job stress? | No, Sometimes, Yes |
| `physical_stress` | Have you been feeling physically stressed by physically demanding tasks at work? | No, Sometimes, Yes |
| `commitment` | How strong is your emotional commitment to this organisation…? | Low, Medium, High |
| `deserved_promotion` | Are you getting the promotion you deserve here? | No, Yes |
| `environment_satisfaction` | How satisfied are you with your work environment…? | Low, Medium, High |
| `training_useful` | Have you benefited from the training the organisation has given you? | No, Yes |

- `CheckInPulseQuestions` defines them once for the web, the app, validation
  (`pulse.*`, each nullable on its own scale) and the mapper. The model's
  `features.PULSE` holds the same words and codes, and `model/tests/test_pulse_parity.py`
  fails if they drift.
- `CheckInWorkflow::submit` saves the check-in and, when `pulse` is sent and
  `pulseAsked()`, the quarter's row in one transaction. `pulseAsked` is true when the
  workspace asks them, the check-in is full, and the quarter has no answers yet or they
  were given with this period's check-in. They change only with the check-in they came
  with. A set sent with a later check-in of the same quarter changes nothing.
- Every answer is sent, a skipped one as `null`. All `null` is "not this quarter":
  stored, so the check-in doesn't ask again until next quarter. Never reaching the gate
  sends no `pulse`, and the next check-in asks again.
- `overview.pulse` gives the page and the app: `enabled`, `ask`, `quarter`,
  `quarter_label`, `next_quarter`, `current` (answers, how many answered, when),
  `questions`, `purpose`, `notice`.
- HR turns them on or off with `check_in_pulse_enabled` (on by default), separately
  from the check-ins, and the change is logged. They are asked only while check-ins are
  on.

## What it feeds

Each department's latest shown monthly result (`teamClimate`), never anyone's own answers, is
stored with every attrition risk score as `team_mood`, `team_engagement` and
`team_leave_thoughts`, beside `months_since_recognition` and `leave_days_365d`
(`AttritionRiskAssessor::SIGNAL_FEATURES`). The general model can't read them; an
organisation's own model tries them and keeps them only if they make it more accurate
(see [Attrition Risk](./attrition-risk.md) and [Model graduation](./model-graduation.md)).
The attrition breakdown reads them as the *team mood*, *recognition gap* and *rest*
indicators.

The **quarterly answers** are the general model's own inputs. The mapper sends the
latest set within 184 days, leaving out any skipped answer, and the breakdown shows
them "in their own words" as the *strain*, *job insecurity*, *weak commitment*,
*passed over*, *workplace discomfort* and *stalled growth* readings.

## Permissions

`check-ins.respond` (answer your own: every built-in role), `check-ins.view` (team
results: HR Manager, Department Head), `check-ins.manage` (the rhythm and the switches: HR
Manager).

## Confidentiality

No assistant tool reads the check-ins; the Data Export excludes `check_ins`
and `check_in_pulses`; `note` is
encrypted and hidden from serialisation; the results props carry counts and means only
(a test holds that no employee name or id reaches them). Confidential, not anonymous:
the row names its employee so the person can see and change their own check-ins.

The quarterly answers are the one exception, and it is stated before the first
question: they reach the person's attrition-risk breakdown and the assistant's reading
of it, for viewers with `analytics.attrition.view`. They reach no other screen, no
export and no activity log.
