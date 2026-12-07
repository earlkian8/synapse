# Check-ins

Once a month, every employee answers six quick questions about how work is going:
mood, job satisfaction, engagement (UWES-3) and how often they have considered
leaving. Answers are **confidential**: nobody at the company reads one person's; HR and
department heads see results for groups of five or more. Data model is ERD §9 ([check-ins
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
> Mobile: Services → How you're doing → Check-in, and a Home card while the month's waits

## Surfaces

The pages share a section control (`CheckInsNav` on `ModuleNav`): **My check-in** for
`check-ins.respond` ‖ **Team results** for `check-ins.view`.

- **`/check-ins/me`**: this month's check-in, one question at a time, beside a drawn
  face that wears the mood answer (and only that answer). Choosing moves on; number keys
  answer; the last step reads every answer back, with a private note (encrypted, owner
  only), before **Save check-in**. Once answered, the month as it was told, with
  **Change my answers** until the month ends. Below, **Your year**: twelve faces, oldest
  first, a month without a check-in in outline; choosing one shows that month. Beside
  it, this quarter's questions (answered, put off or waiting, with a way into this
  month's check-in to answer or change them) and *Who sees your check-in*, which gains
  a row saying the quarterly questions are different.
- **`/check-ins/results`**: a month picker; tiles for answered (of active employees),
  mood (1–5), engagement (0–6) and the share who often or always think of leaving; **mood
  over the year** as 100% stacked columns (an outlined month had fewer than five
  answers); three small single-scale line charts (satisfaction, engagement, often think
  of leaving); **by team**, sorted by name. HR with `check-ins.manage` has the **Monthly
  check-ins** on/off switch, and a **Quarterly questions** switch beside it (off while
  monthly check-ins are off).
- **Mobile**: `app/check-in/index.tsx` (this month on the hero card, the year of faces,
  a month's answers, who sees it) and `app/check-in/answer.tsx` (the questions as a
  modal, one per page, then the quarterly gate and questions when asked, then the
  read-back and note). Home shows five faces while the
  month's check-in waits (`check_in_due` on the session); tapping one opens the
  questions with that mood chosen.

## How it works

`App\Support\CheckIns`:

- `CheckInQuestions`: the six questions, their scales and validation, defined once for
  the web, the app and the request (`CheckInRequest`).
- `CheckInPeriod`: a month is the organisation's (`OrganizationClock`), named by its
  first day.
- `CheckInWorkflow`: `submit` (one row per employee per month; answering again changes
  it; refused when check-ins are off or the person isn't currently employed),
  `overview` (what the person sees) and `due`. Not activity-logged.
- `CheckInResults`: `period` (company, departments and the pooled "Other teams"),
  `trend` (twelve months) and `teamClimate` (each department's latest shown result in
  the last three months). A group is shown only with `MIN_GROUP` = 5 answers. Hidden
  departments are pooled, and the smallest shown one joins a pool still under five, so
  no hidden group is a difference of shown ones.
- `CheckInReminders` and `check-ins:remind` (daily 09:00): on the organisation's 1st,
  "Your {month} check-in is open"; on its 20th, a reminder to whoever hasn't answered.

## The quarterly questions

Once a quarter, after the monthly six, a gate page shows the purpose and the notice
(`CheckInPulseQuestions::PURPOSE`, `::NOTICE`): unlike the monthly answers, these go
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
  workspace asks them and the quarter has no answers yet, or they were given with this
  month's check-in. They change only with the check-in they came with. A set sent in
  a later month of the same quarter changes nothing.
- Every answer is sent, a skipped one as `null`. All `null` is "not this quarter":
  stored, so the check-in doesn't ask again until next quarter. Never reaching the gate
  sends no `pulse`, and the next check-in asks again.
- `overview.pulse` gives the page and the app: `enabled`, `ask`, `quarter`,
  `quarter_label`, `next_quarter`, `current` (answers, how many answered, when),
  `questions`, `purpose`, `notice`.
- HR turns them on or off with `check_in_pulse_enabled` (on by default), separately
  from the monthly check-ins, and the change is logged. They are asked only while
  monthly check-ins are on.

## What it feeds

Each department's latest shown result (`teamClimate`), never anyone's own answers, is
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
results: HR Manager, Department Head), `check-ins.manage` (the on/off switch: HR
Manager).

## Confidentiality

No assistant tool reads the monthly check-ins; the Data Export excludes `check_ins`
and `check_in_pulses`; `note` is
encrypted and hidden from serialisation; the results props carry counts and means only
(a test holds that no employee name or id reaches them). Confidential, not anonymous:
the row names its employee so the person can see and change their own months.

The quarterly answers are the one exception, and it is stated before the first
question: they reach the person's attrition-risk breakdown and the assistant's reading
of it, for viewers with `analytics.attrition.view`. They reach no other screen, no
export and no activity log.
