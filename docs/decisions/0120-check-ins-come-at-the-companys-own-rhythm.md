# 0120 — Check-ins come at the company's own rhythm

- **Status:** Accepted
- **Date:** 2026-12-14
- **Amends:** [0102 — Confidential mood check-ins](./0102-confidential-mood-check-ins-and-what-only-your-records-hold.md)
  (one check-in a month, one row per employee per month)
- **Related:** [0115 — Attrition reads how people say the job feels](./0115-attrition-reads-how-people-say-the-job-feels.md);
  module docs: [Check-ins](../modules/check-ins.md), [Attrition Risk](../modules/attrition-risk.md);
  tables: [check-ins tables](../database/check-ins-tables.md).

## Context

Check-ins were monthly by design. Companies differ: a call centre wants to see a bad
week while it is still that week, a small office is happy to be asked once a quarter.
The request was for check-ins "flexible enough to conduct monthly, daily, weekly etc,
based on the company's configuration", without becoming a chore for employees or HR.

Two things limit how often the six questions can be asked:

- **Fatigue.** Six questions every day is a survey nobody finishes honestly, and a
  falling response rate makes every group result thinner.
- **The measures and the model.** Job satisfaction, UWES-3 and the turnover-intention
  item were validated over about a month. The attrition model's team climate
  (`teamClimate`, ADR 0102) is a department's monthly result. If one company measured
  engagement daily and another quarterly, the same number would mean different things.

The five-person rule (ADR 0102) also counted **answers**. With daily check-ins, one
person answering twenty days would look like a group of twenty.

## Decision

- **One rhythm per company**, `organizations.check_in_rhythm`: `daily`, `weekly`,
  `fortnightly`, `monthly` (default, so nothing changes for anyone today) or
  `quarterly`. HR sets it on Team results (`check-ins.manage`); the change is logged
  and applies at once.
- **Periods** (`CheckInRhythm`) are named by their first day on the organisation's
  clock. Weeks start on Monday. Fortnights are counted from Monday 2024-01-01, so they
  line up across companies and never depend on when the rhythm was chosen.
- **Full and quick check-ins.** Monthly and quarterly ask all six questions every time.
  Shorter rhythms ask all six with a person's **first check-in of each month**, and the
  mood alone (`CheckInQuestions::QUICK`) in the rest. Engagement and leaving are then
  measured about monthly at every rhythm, a daily check-in costs one tap, and the full
  questions ask about "the past month" under a shorter rhythm. A quick row stores
  `full = false` and nulls for the other five. Changing a check-in keeps its kind.
- **Daily asks on working days only** (`CheckInWorkdays`): the person's shift
  (Monday–Friday when none resolves), their site's holidays, and approved full-day
  leave. A half day still asks. On a day off, nothing is due, nothing counts as missed,
  and a save is refused with the reason.
- **Rows keep their rhythm.** `check_ins.rhythm` is stored and the unique key becomes
  (`employee_id`, `rhythm`, `period`), so a change of rhythm never rewrites or collides
  with what was answered.
- **Results are read over a window HR picks** (day, week, two weeks, month, quarter),
  never finer than the rhythm (`CheckInRhythm::windowsFor`). Each person counts
  **once** per window: their check-ins in it are averaged, the full measures over their
  full check-ins only. `MIN_GROUP` = 5 now counts **people**. Mood and the full
  measures are suppressed separately, each with the complementary pooling of ADR 0102,
  the full measures seeded with the mood's pool so no hidden figure is a difference of
  shown ones.
- **The attrition model keeps reading monthly windows.** `teamClimate` reads the
  department's latest month in which five or more people gave a full check-in. A
  company's rhythm cannot change what `team_mood`, `team_engagement` and
  `team_leave_thoughts` mean.
- **The quarterly questions** (ADR 0115) come only with a full check-in, once a quarter
  as before.
- **Reminders follow the rhythm:** none for daily (the Home card is enough); weekly on
  Monday; fortnightly on its first and tenth days; monthly on the 1st and the 20th;
  quarterly on its first day and the first of its last month.
- **The app.** The session carries `check_in` (`quick`, `prompt`, `rhythm`,
  `period_label`). A quick check-in is saved by tapping a face on Home. Old apps keep
  working: `overview` still sends `history` and `months`, and a quick save that sends
  all six stores the mood only.

## Consequences

- A company can ask daily without making anyone answer six questions daily, and the
  model's inputs stay comparable between companies.
- With daily, weekly or two-weekly check-ins, a small team may show a mood but a dash
  for engagement and leaving: five people checked in, fewer than five gave a full one.
  Reading by month or quarter is the remedy, and the screen says so.
- A full check-in at any rhythm counts as the month's, so moving from monthly to weekly
  mid-month doesn't ask the six again. A period belongs to the month it starts in, so
  moving from quarterly in a quarter's second or third month does ask them again. Each
  person still counts once in the month's results.
- Rolling the migration back deletes every row that is not a full monthly one: the old
  table cannot hold them.
- Daily check-ins depend on schedules being right: someone with no shift and no
  roster is asked Monday to Friday.
