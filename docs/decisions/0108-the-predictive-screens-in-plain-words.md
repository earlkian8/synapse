# 0108 — The predictive screens in plain words

- **Status:** Accepted
- **Date:** 2026-11-24
- **Related:**
  - [0098 — The predictive screens say why](./0098-the-predictive-screens-say-why.md)
    (the exact reasons, kept; its charts, replaced);
  - [0099 — Each breakdown is a decision brief](./0099-each-breakdown-is-a-decision-brief.md)
    (its four tabs become three; its verdicts, steps and scenarios are reworded);
  - [0101 — The attrition model reads withdrawal](./0101-the-attrition-model-reads-withdrawal.md)
    (its indicators, named as feelings);
  - [0106 — AI explains each prediction](./0106-ai-explains-each-prediction-in-plain-words.md);
  - module docs: [Attrition Risk](../modules/attrition-risk.md),
    [Promotion Readiness](../modules/promotion-readiness.md),
    [Performance Forecast](../modules/performance-forecast.md),
    [Model graduation](../modules/model-graduation.md).

## Context

HR could not read the predictive screens. Pilot comments said so ("The machine learning
part of the system can be a bit confusing and requires proper technical learning"), and
the screens showed why:

- They led with numbers that mean nothing alone: `64 / 100`, `Withdrawal +18`, "average
  risk 50, mean score across cohort", "3.6× the average".
- A breakdown drew about ten kinds of chart: a contribution waterfall, peer dot strips,
  survey histograms, level meters, what-if dumbbells, a scatter map, a response curve, a
  rating curve, a chance bar, a score line. Most showed the model or everyone else, not
  the person.
- Reasons that only make sense inside a model were stated as facts: "raised most by none
  withdrawal (never absent, never late)".
- 109 of the demo's 119 people are *At watch*. A ranked list of them says nothing about
  what to do.
- Model graduation, which concerns a decision made once or twice a year, sat above the
  people.

## Decision

**Each screen answers who, why, and what to do, in that order and in everyday words.**

**The page is three groups, not a ranked list.** One tile per group says how many people
are in it and what that asks of the reader ("High risk, 2 people, talk to them this
week"), and filters to it. Below, the people sit under their group, most pressing first,
eight at a time, each with one sentence. Scores are not in the list. The three pages
share one frame (`PredictionPage`).

**A breakdown is three tabs.** *Summary* is enough by itself: the answer, the reasons as
sentences, what to do and what could help. *Their record* is the person's own history.
*How we got this* shows the score as a sum.

**A chart must be about that person.** Kept or added:

| Chart | Says |
|---|---|
| Where they stand | the three groups side by side, with the person on theirs (a forecast adds how far it could reach) |
| Ten people | a chance as people: "about 4 in 10 people with appraisals like theirs were promoted" |
| Their appraisals | each result, then the next one expected or needed |
| Their earlier results | a dot per check, a row per group |
| Attendance, appraisal parts | their own months and sections |

Everything else is gone: the waterfall, peer comparison, survey histograms, level meters,
what-if tracks, appraisal map, next-appraisal curve, rating curve, trajectory, chance bar,
and the headline cards. The workforce charts in Reports (ADR 0099) are not part of these
screens and stay.

**Numbers become things people already count.** Shares are "about 3 in 10". Durations are
"2 years and 7 months". Points are a size (big, medium, small effect). A model's check is
"in 100 repeated tests, your model did better 64 times". Thresholds are whole percentages,
rounded up so that meeting a goal always counts. A score is never rounded into the next
group ("59.6", not "60", below a target of 60).

**Odd reasons are shown and named as odd.** The model reads facts together, so one can
count in a direction that looks wrong alone. Dropping it would misstate the score; showing
it bare is what confused people. It now carries "This looks odd, because good attendance is
a good thing… do not act on it alone", prompts no step, and is never the sentence in the
list. The list uses the strongest reason that makes sense by itself. Failing that, it uses
the clearest sign on record, worded "Worth asking about: …", because a sign outside the
score is not a reason for it.

**The behavioural indicators are feelings with a strength.** "Not being recognised, strong
sign" instead of "Recognition gap · feeling unrecognised". The official names, levels and
whether each counts in the score are in *How we got this*.

**Nothing is lost to whoever checks it.** *How we got this* holds the exact points, usual
values, leave rates, inputs on record, range and confidence as plain tables. The points
still add up to the score.

**Official names stay.** *Stable / At watch / High risk*, *Low / Medium / High*, *Below
target / On track / Exceeds*, the verdict labels, *Run assessment*, *Explain this score* and
*Model graduation* are used by the reports, the assistant and the evaluation instruments.
Each now comes with its meaning.

**Graduation moves to the foot of the page** as "Where these results come from", and to
the top only while a trained model awaits a decision. Its modal loses its meters, says the
check in sentences, and keeps the figures behind *See the numbers*.

**The AI reading follows suit.** Its prompt bans points, scores and jargon, asks for
people out of ten, and says to name an odd reason as odd. The page shows which way each
reason pushes instead of its points.

## Consequences

- A reader can act from one tab without knowing what a score, a tier or a point is.
- The wording is rules over stored results (`explain.ts`, `signs.ts`, `brief.ts`), so it
  costs nothing, works offline and can't state what the record does not hold.
- "Big / medium / small" uses fixed cuts (attrition 12 and 5 points, readiness 15 and 5).
  They are a reading aid; the exact figure is one tab away.
- Where someone ranks among peers is no longer drawn. The report still lists everyone.
- Runs from before explanations show the answer and say their reasons were not kept.
- Screenshots and test steps that name the old tabs (*Reasons*, *What would lower it*, *Next
  appraisal*, *Track record*, *Record*) describe the earlier design.
