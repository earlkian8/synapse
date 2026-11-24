# Attrition Risk

The third **Predictive Workforce Analytics** surface, alongside
[Promotion Readiness](./promotion-readiness.md) and
[Performance Forecast](./performance-forecast.md). HR runs an **assessment** that scores
every active employee's flight risk with a trained model, producing a 0–100 **risk
score**, a **Stable / At watch / High risk** tier, a **confidence**, and the **factors**
behind each score — so a retention conversation can happen before a resignation, not
after. Predictions come from the standalone **ML inference service** (FastAPI, see
`model/api`), called server-side; everything is tenant-scoped (ADR 0005). See
[ADR 0043](../decisions/0043-attrition-risk-trained-on-the-attrition-surveys.md) for the
design and [attrition-risk tables](../database/attrition-risk-tables.md) for the schema.

> Status: **Active** · Route prefix: `/analytics/attrition`
> Sidebar: Analytics & AI → Attrition Risk (gated by `analytics.attrition.view`)

## Surfaces

- **`/analytics/attrition`** — three group tiles (*High risk: talk to them this week*,
  *At watch: check in when you can*, *Stable: nothing to do now*), each with its count and
  filtering to its people; a search; then the people under their group, highest first,
  eight at a time, each with **one sentence** ([ADR 0108](../decisions/0108-the-predictive-screens-in-plain-words.md)).
  The sentence is the strongest reason that makes sense by itself, else the clearest sign
  on record ("Worth asking about: no leave taken in the last 12 months"). Pay is never
  given an amount here. HR can **run a new assessment**, choose an earlier one (a notice
  says the results are older) or **delete** one from the ⋯ menu. The workforce view is the
  **Attrition Risk report** in [Reports](./reports.md), linked as "Full report".
  `?person=<employee id>` opens that person's breakdown, which is how the other
  predictive screens link to it.
- **The breakdown** is three tabs ([ADR 0108](../decisions/0108-the-predictive-screens-in-plain-words.md)):
  - *Summary*: the **answer** — a verdict (Act now / Check in soon / No action needed, or
    Exit in progress) as a sentence that reads the risk beside their forecast and
    readiness, what the group means, the person standing on the Stable–At watch–High risk
    scale, the score, and notes (the group changed, few inputs on record, an old run).
    **Why**: each reason as a sentence, biggest first, with its size (big, medium, small)
    and, when the data backs it, how often people like this left ("about 3 in 10 …,
    against about 2 in 10"). A reason that looks wrong by itself says so and says not to
    act on it alone. Clear signs outside the score follow, labelled as such. **What to
    do**: a one-on-one talk with questions built from the person's own reasons, then a
    step per reason worth acting on and per clear sign. **What could help**: a promotion,
    regular employment, a raise, or all of them, as *would lower the risk*, *little
    difference* or *would not help*. **Their other results**, each opening the person
    there. Last, **Explain this score**: on request an LLM explains it
    ([ADR 0106](../decisions/0106-ai-explains-each-prediction-in-plain-words.md)). It never
    sees the person's name, pay or leave types; it is saved on the result and shown again
    only to viewers who may see everything it read.
  - *Their record*: every **sign of how they may be feeling** (the behavioural indicators
    of [ADR 0101](../decisions/0101-the-attrition-model-reads-withdrawal.md) and
    [0102](../decisions/0102-confidential-mood-check-ins-and-what-only-your-records-hold.md),
    named as feelings, with what each was read from and no, slight, clear or strong sign);
    their earlier results as a dot per check in a row per group; attendance by month,
    appraisals, employment and promotions, leave, training and awards, each only for a
    viewer who may open that module.
  - *How we got this*: the score as a sum — a typical employee's score, each reason's
    exact points ([ADR 0098](../decisions/0098-the-predictive-screens-say-why.md)) with the
    usual value and the leave rate behind it, and the total; every input with its recorded
    value or "Not on record", and the share on record; which signs count in the score, by
    their research names, and why the others do not; and what the system learned from.
    Runs from before ADR 0098 say their reasons were not kept.

## How an assessment works

`App\Support\Ml\AttritionRiskAssessor` is the single source of truth for "assess
attrition risk":

1. Gather all **active** employees with their promotions and four 90-day attendance
   aggregates (tracked days, absences, late arrivals, overtime minutes).
2. `App\Support\Ml\AttritionFeatureMapper` maps each to the model's eight inputs:

   | Input | From |
   |---|---|
   | `employment_type` | Employee record (`regular`, `probationary`, `part_time`, `contractual`) |
   | `tenure_years` | `date_hired` |
   | `monthly_salary` | `basic_salary` |
   | `ever_promoted`, `years_since_promotion` | Latest promotion; never promoted = the whole tenure |
   | `absences_90d` | Attendance days with status `absent` (leave, rest days, holidays excluded) |
   | `lates_90d` | Attendance days with `late_minutes > 0` |
   | `overtime_hours_90d` | Sum of worked `overtime_minutes` ÷ 60 |

   Values go in their natural units; the model bands them itself, and reads absences and
   late arrivals together as **withdrawal** — the ERP never computes an indicator
   ([ADR 0101](../decisions/0101-the-attrition-model-reads-withdrawal.md)). An employee with **no
   attendance tracked** in the window gets no attendance inputs (they are imputed, and
   confidence drops to 5/8) rather than zeros that would claim a perfect record. No
   demographic or protected attribute is ever sent.
3. The batch is scored by the inference service (`MlClient::predict('attrition', …)`).
4. The result is persisted as an `AttritionRiskRun` header (model version, tier counts,
   average risk and confidence, and the `reference` its scores are read against,
   indicator definitions included) with one `AttritionRiskScore` per employee
   (probability, score, tier, confidence, factors, `explanation` — baseline, scenarios
   and indicator readings — and the feature snapshot for audit). The run is
   activity-logged (`attrition-risk`).

If the service is unreachable, or running without the attrition model trained, the
action degrades gracefully — a plain "temporarily unavailable" toast, no run recorded —
and the page shows the same message as a banner; existing assessments stay visible.
Nothing about the model itself (algorithm, version, metrics) reaches the browser.

## The model

An **RBF support-vector machine**, isotonically calibrated, trained on the merged export
of an attrition survey (`model/data/raw/attrition_dataset.csv`), cleaned by
`model/synapse_ml/attrition/survey.py`: 199 usable responses, 55 who resigned
voluntarily and 144 still employed. See `model/notebooks/01_attrition_model.ipynb`. The
survey data lives in the git-ignored `model/data/` (see `model/data/README.md`).

- **Its inputs:** employment type, tenure, pay, time since the last promotion and whether
  there was one, and **withdrawal**: absences and late arrivals over 90 days, read
  together as a behavioural indicator of emotional disengagement
  ([ADR 0101](../decisions/0101-the-attrition-model-reads-withdrawal.md)). Overtime is
  recorded but not an input: its leave rate is flat across its bands.
- **How good it is:** ROC-AUC **0.715** on 30 splits no choice was made on (chance is
  0.50; the model before withdrawal scored 0.698), **0.678** in nested cross-validation
  (before: 0.671), PR-AUC 0.44 against a 0.28 base rate, permutation test p = 0.01. Real,
  but modest; the survey's ceiling is about 0.67–0.72.
- **Emotional factors:** four behavioural indicators are read for every person
  (`synapse_ml/attrition/indicators.py`): withdrawal (in the score), career stagnation
  (in the score through the promotion inputs), workload strain and effort–reward
  imbalance (tested, not in the score — both rest on overtime and made it less
  accurate). Pay against peers was tested and dropped. They indicate a feeling; they do
  not measure one.
- **Its limit:** the survey's two sources reached different populations, and a model
  trained on one does not rank the other well. Treat scores as a provisional,
  population-level prior until the model is retrained on this organisation's own
  departures.
- **Reading the score:** it is *relative*, not a probability — 70 means the profile
  looks much more like people who left than people who stayed. Tiers cut at 33 / 66.
- **Factors** are exact Shapley values against a typical employee (the medians and modes
  the pipeline's imputers learned): a typical employee's score plus every factor is the
  score, an input not on record is never a reason, and effects under two points are
  shown together as "smaller effects". Withdrawal is one factor, with the two counts it
  was read from. Each factor carries the survey's leave rates for the employee's band or
  level and the typical one (`model/artifacts/attrition/evidence.json`, written by the
  notebook beside the model; an organisation's own model stores its records' table). See
  [ADR 0098](../decisions/0098-the-predictive-screens-say-why.md).

## Where these scores come from (model graduation)

The page carries the **model graduation** strip at its foot (see
[Model graduation](./model-graduation.md) and
[ADR 0046](../decisions/0046-model-graduation-trains-on-the-organisations-own-records.md)):
these scores come from a survey of workers at other employers until the organisation's
own history can replace it.

This surface's own model would learn **who has actually resigned here**, from the
**stored risk scores** — each the record exactly as it was scored, since tenure, salary
and last quarter's attendance can't be rebuilt afterwards. Per person, scores are taken
at least a year apart; each counts once its year has passed; only a *resignation* is
leaving, and other exits (and departures with no offboarding record) are left out. The
surface stays *General model* until the first assessment stores scores. The checklist:

- **100 resignations within a year of a risk score** — with a projection at the
  organisation's recent pace, and notes on scores still inside their year;
- **100 risk scores followed by a year of staying** — fills on its own;
- **90 % of departures with a recorded type** — process every departure through
  Offboarding;
- **the prediction service is ready.**

A trained model is judged by how often it ranks someone who resigned above someone who
stayed (ROC-AUC), against the general model and a coin flip.

The field list shows **used in every score**: employment type, hire date, salary, time
since last promotion, and the three 90-day attendance counts. **Kept for your own
model** ([ADR 0102](../decisions/0102-confidential-mood-check-ins-and-what-only-your-records-hold.md)):
team mood, engagement and thoughts of leaving (the department's latest shown check-in
result, never the person's answers), time since last recognition, and leave taken over
the last year. Every score stores them (`AttritionRiskAssessor::SIGNAL_FEATURES`); the
general model can't read them, and the organisation's own model is fitted with and
without them and keeps them only when they win in 90% of re-checks. **Recorded, but not
used**: department, training completions, and departure type (counted against the
people who left — it is what the organisation's own model learns from). **Not recorded
anywhere**: pay against market.

## The assistant

`App\Services\Assistant\Modules\AttritionRiskModule`, on the shared
`PredictiveModule` ([ADR 0058](../decisions/0058-assistant-attrition-promotion-and-forecast.md)).
Reads need `analytics.attrition.view`; everything else `analytics.attrition.manage`.

- **Reads:** `attrition_risk_summary` (counts by tier, averages, the change since the
  previous assessment), `find_attrition_risks` (by tier, department or name, highest
  first), `get_attrition_risk` (score and tier, confidence, what moves it, the behavioural
  indicators — never effort–reward imbalance, which is read from pay — the inputs on
  record and those estimated, the previous assessment), `get_attrition_model_status`.
- **Pay never reaches the model.** `monthly_salary` is not stated, a factor it drove is
  left out, and the card says only that pay is one of the inputs.
- The guidance treats a score as a prompt for a supportive check-in — never grounds for
  discipline, dismissal or holding someone back, never to be told to the person.
- **Reads come from the stored runs**, never the live model, so they work while the
  inference service is off. Reading a named person's score is audited as `viewed`
  ([ADR 0027](../decisions/0027-assistant-employee-retrieval-and-disclosure-policy.md));
  lists and summaries are not, and the pre-model topic brief carries counts only, never
  names.
- **Writes** go through `App\Support\Ml\AttritionRiskAssessor`, which gained `run($actor, $channel)` and
  `delete($run, $channel)` — the run controller now calls `delete()` too — and
  `ModelGraduation` (`train` / `activate` / `revert`, also with `$channel`). Each is
  audited "… via assistant".
- **Confirmed:** `delete_attrition_assessment` (the card says which run the page would show next) and
  `switch_attrition_model` (`own` — the newest model that passed its check — or `general`).
  `run_attrition_assessment` and `train_attrition_model` run directly: a run is a new snapshot, and training only
  produces a candidate.
- Words are the page's (`App\Support\Ml\PredictionWording`).

## Permissions

`analytics.attrition.view` (the overview & detail), `analytics.attrition.manage` (run /
delete an assessment; train, switch to and switch back from the organisation's own model). **HR Manager** gets both; **Department Head** gets view; Super
Admin bypasses all gates. Reports show the latest run as an *Attrition risk* signal chip
on the Workforce and Attendance groups.

## Running it locally

1. `model/`: place the two survey exports in `data/raw/` (see `data/README.md`), then
   execute `notebooks/01_attrition_model.ipynb` once (writes `artifacts/attrition/`).
2. `model/`: `.venv/Scripts/python.exe -m api` (port 8001; `/health` should list
   `attrition`).
3. `server/`: `php artisan migrate`, then open **Analytics & AI → Attrition Risk** and
   **Run assessment**.

## Out of scope (this cut)

Per-organisation retraining on offboarding history, scheduled re-assessment, writing a
risk flag onto the employee record, and an assistant capability.
