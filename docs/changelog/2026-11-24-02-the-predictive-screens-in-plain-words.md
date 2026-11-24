# The predictive screens in plain words

HR found Attrition Risk, Promotion Readiness and Performance Forecast confusing: scores
out of a hundred, points, tiers and about ten kinds of chart. Each screen now answers who,
why and what to do, in everyday words. The only charts left are about the person being
looked at. See
[ADR 0108](../decisions/0108-the-predictive-screens-in-plain-words.md).

## Highlights

- **Three groups instead of a ranked list.** Each tile says how many people are in the
  group and what to do ("High risk, 2 people, talk to them this week"), and filters to it.
  Each person has one sentence. The headline cards, scores and average figures are gone.
- **Three tabs instead of four.** *Summary* (the answer, why, what to do, what could
  help), *Their record*, and *How we got this*.
- **Charts only about that person**: where they stand, a chance as ten people, their
  appraisals with the next one expected or needed, their earlier results, their attendance.
  Removed: the contribution waterfall, peer comparison, survey histograms, level meters,
  what-if tracks, appraisal map, next-appraisal curve, rating curve, trajectory and chance
  bar.
- **Reasons are sentences** with a big, medium or small effect. One that looks odd by
  itself ("not absent or late at all" raising risk) says so, and says not to act on it
  alone. It used to read "raised most by none withdrawal".
- **The emotional indicators are named as feelings** ("Not being recognised, strong sign").
- **The figures are all still there**, as plain tables, in *How we got this*.
- **Model graduation** is "Where these results come from", at the foot of the page. It
  moves to the top only when a model awaits a decision. Its checks are sentences, with the
  figures behind *See the numbers*.

## Frontend

- `prediction-insights`: `PredictionPage` (one frame for the three pages), `PeopleGroups`,
  `AnswerCard`, `LevelScale`, `OutOfTen`, `ReasonList`, `PointsTable`, `LevelHistory`,
  `AppraisalColumns`, one `ServiceBanner`. `lib.ts` words shares, durations and groups; a
  score is never rounded into the next group.
- `attrition-risk`: `signs.ts`, `SignList`, `HelpList`; `explain.ts` and `brief.ts`
  rewritten. `promotion-readiness` and `performance-forecast` likewise.
- `model-graduation`: `GraduationStrip` and `GraduationDialogs` replace `GraduationPanel`;
  meters removed; `comparisonInWords`.
- Deleting a run asks in a dialog, and an earlier run says it is older.
- Accessibility: no WCAG A/AA findings from axe on the three pages' content and every tab,
  light and dark.

## Backend

- `PredictionInterpreter`: the AI reading quotes no points or scores, gives shares as
  people out of ten, and names an odd reason as odd. `PredictionDigest` no longer points to
  a *Reasons* tab.
- `AttritionGraduation`: the attendance note says the usual figure is used.

## Notes

- The official names (*Stable / At watch / High risk*, *Low / Medium / High*, *Below
  target / On track / Exceeds*, the verdict labels, *Run assessment*, *Explain this score*)
  are unchanged, because the reports, the assistant and the evaluation instruments use
  them.
- The workforce charts in Reports are unchanged.
- Help articles and module docs are updated. The alpha test cases that name the old tabs
  (*Reasons*, *What would lower it*, *Next appraisal*, *Track record*) and the strip "under
  the page header" describe the earlier design.
