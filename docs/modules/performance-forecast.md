# Performance Forecast

The second **Predictive Workforce Analytics** surface (after
[Promotion Readiness](./promotion-readiness.md)). HR runs a **forecast** that
projects every active employee's **next-period performance rating** (0–100) using a
trained machine-learning model, producing the **range** it is likely to land in, a
**Below / On track / Exceeds** band with the **chance that band is right**, and the
employee's **rating trajectory** behind it — to plan reviews, coaching and
development ahead of the cycle. Once the period is appraised, the run is checked
against what actually happened. Predictions come from the standalone **ML inference
service** (FastAPI, see `model/api`), called server-side; everything is
tenant-scoped (ADR 0005). See
[ADR 0018](../decisions/0018-performance-forecasting.md) for the design and
[performance-forecast tables](../database/performance-forecast-tables.md) for the
schema. The model and the way records reach it are specified by
[ADR 0045](../decisions/0045-performance-and-promotion-models-that-can-be-relied-on.md).

> Status: **Active** · Route prefix: `/analytics/performance-forecast`
> Sidebar: Analytics & AI → Performance Forecast (gated by `analytics.performance.view`)

## Surfaces

- **`/analytics/performance-forecast`** — three group tiles (*Below target: plan support
  early*, *On track*, *Exceeds*), each with its count and filtering to its people; a
  search; then the people under their group, whoever needs help first, each with a
  sentence ("Last appraisal 56, next expected 58, likely between 50 and 66",
  [ADR 0108](../decisions/0108-the-predictive-screens-in-plain-words.md)). The line above
  names the **target period**. At the foot, **How this forecast did** in sentences, and who
  was **not forecast** (no completed appraisal before the period, with the reason). HR can
  **run a new forecast**, choose an earlier one or **delete** one from the ⋯ menu. The
  workforce view is the **Performance Forecast report** in [Reports](./reports.md), linked
  as "Full report". `?person=<employee id>` opens that person's breakdown.
- **The breakdown** is three tabs ([ADR 0108](../decisions/0108-the-predictive-screens-in-plain-words.md)):
  - *Summary*: the **answer** — a verdict (Plan support now / On track / Expected to
    exceed) as a sentence that reads the forecast beside readiness and flight risk, the most
    likely result and its range, the person standing on the Below–On track–Exceeds scale
    with that range under them, and **ten people** split by how their next result would
    land; the actual result once there is one. **Why**: one sentence on the latest appraisal
    and what usually follows one like it, over **their appraisals** as columns ending in the
    expected one with its range. **What to do** (goals, the weakest appraisal part, a
    halfway check-in, more responsibility). **Their other results**. Last, **Explain this
    forecast**, the AI reading of
    [ADR 0106](../decisions/0106-ai-explains-each-prediction-in-plain-words.md): it never
    sees the person's name or leave types, and is shown again only to viewers who may see
    everything it read.
  - *Their record*: earlier forecasts for them against what they got, the latest appraisal
    part by part, attendance, employment, leave, training and awards, as far as the viewer
    may see them.
  - *How we got this*: the one record it reads, the exact chance of the group and what the
    range means (four in five similar cases), where the groups begin, any note about a value
    held at the model's trained range, and what the system learned from.

## How a forecast works

`App\Support\Ml\PerformanceForecaster` is the single source of truth for "forecast
performance":

1. Gather all **active** employees, with their performance evaluations and each one's
   period eager-loaded.
2. The forecast targets the **next non-closed evaluation period** (the soonest cycle
   that is not yet `closed`), stored on the run; `null` when none exists.
3. `App\Support\Ml\PerformanceFeatureMapper` cuts each record at that period:
   `AppraisalHistory` keeps only **completed** appraisals whose period **ended before the
   target period began**, as `overall_percent`. A forecast never reads its own period's
   appraisal — not a draft of it, and not a finished one. It sends one input,
   `rating_latest`; nothing else the ERP records adds anything (ADR 0045 §1).
4. The batch is scored by the inference service (`MlClient::predict('performance', …)`),
   which declines an employee with nothing to forecast from.
5. The result is persisted as a `PerformanceForecastRun` header (target period, band
   counts, averages, and `unassessed` — declined employees with the reason: no appraisal,
   one still in draft, or only appraised in the period being forecast) with one
   `PerformanceForecast` per forecast employee (rating, range, band, confidence, the
   feature sent, the appraisals behind it, and any warnings). The run is activity-logged.

### How a forecast did

Once the target period has completed appraisals, `App\Support\Ml\ForecastTrackRecord`
checks the viewed run against them: the average miss, how many actual ratings landed
inside their forecast range (the promise: about four in five), and how often the band was
right against what the confidence said to expect. The page withholds a verdict below 20
checked forecasts, and says plainly when ratings here move more than the reference's.
Each employee's dialog marks their actual result on the expected column.

If the inference service is unreachable, the action degrades gracefully — a plain
"temporarily unavailable, try again shortly" toast, no run recorded — and the page
shows the same message as a banner; existing forecasts stay visible.

Nothing about the model itself reaches the browser. `ServiceBanner` renders **only**
when the service is down, the page's `service` prop carries liveness and nothing
else, and an `MlException`'s message is written for the person who clicked the
button — never a shell command, a status code, or the service's response body,
which are logged server-side instead. This is an HR screen, not a model dashboard.

## Where these scores come from (model graduation)

The page carries the **model graduation** strip at its foot (see
[Model graduation](./model-graduation.md) and
[ADR 0046](../decisions/0046-model-graduation-trains-on-the-organisations-own-records.md)).

This surface's own model would learn **how ratings here actually move from one cycle to
the next**. One example is a completed appraisal and the same person's next one, in
consecutive cycles (different periods, at most 400 days apart); every later rating is
known the day it is completed, so nothing waits. The checklist:

- **235 ratings compared with the one before** — 234 + one per input pins the spread
  the forecast's range is built from within 10 % (Riley et al., 2019); pairs over
  13 months apart are noted as not counting;
- **2 review cycles with the one before to compare** — three cycles in a row, so no
  single year's mood is all it learns;
- **80 % of comparisons scored on an unchanged form** (ADR 0028);
- **the prediction service is ready.**

A trained model is judged by **average miss** (points) against the general model and
against simply repeating each person's last rating, and its likely ranges must hold
70–90 % of the ratings that followed. Once switched to, runs record it, and the
forecast detail and track record speak of the organisation's own history rather than
the reference workforce.

The field list shows the *latest completed appraisal* before the forecast period as
used in every forecast; earlier ratings, tenure, certifications, attendance, training,
department and employment type are recorded but add nothing once it is known. Deadline
adherence and peer feedback are not recorded anywhere.

## The model

**Gradient boosting with conformal intervals** — trained on a 100,000-row reference
workforce read one cycle shifted (last year's rating → this year's;
`model/synapse_ml/performance/`, notebook `02_performance_model`).

- **Predicted rating (0–100)** — a monotone `HistGradientBoostingRegressor`: a better
  latest appraisal never forecasts a worse next one. Held out: MAE 4.6, R² 0.845.
- **Range** — the interval four in five next ratings land in, from how far next ratings
  actually strayed from forecasts like this one on reference rows the model never saw
  (Mondrian split-conformal, 20 regions). Held out: 79.5 % inside, every region within
  about two points of 80 %.
- **Band** — the predicted rating cut at 60 and 80 (the reference's quartiles).
- **Confidence (0–1)** — the chance the next rating lands in that band. Stated and
  observed agree across the range; near a band edge it is honestly about a coin flip.
  (It used to be the share of inputs present, which measured nothing about accuracy.)

Recorded property of the reference: ratings there drift up about two points a year, so
forecasts do too. The track record is how an organisation sees whether that holds for it.

## The assistant

`App\Services\Assistant\Modules\PerformanceForecastModule`, on the shared
`PredictiveModule` ([ADR 0058](../decisions/0058-assistant-attrition-promotion-and-forecast.md)).
Reads need `analytics.performance.view`; everything else `analytics.performance.manage`.

- **Reads:** `performance_forecast_summary` (the target period, counts by band,
  averages, and how the forecast did — `ForecastTrackRecord`, with no verdict below 20
  checked), `find_performance_forecasts` (by band, department or name; `declined: true`
  for who was left out), `get_performance_forecast` ("74% (likely 66–81) · On track, 71%
  chance", the appraisals it rests on, the actual result once there is one),
  `get_forecast_model_status`.
- The Performance capability's appraisal brief quotes the latest forecast the same way.
  It used to call it a score "on the 1–5 index"; forecasts are attainment on 0–100.
- The guidance treats a forecast as a planning aid, never a rating.
- **Reads come from the stored runs**, never the live model, so they work while the
  inference service is off. Reading a named person's score is audited as `viewed`
  ([ADR 0027](../decisions/0027-assistant-employee-retrieval-and-disclosure-policy.md));
  lists and summaries are not, and the pre-model topic brief carries counts only, never
  names.
- **Writes** go through `App\Support\Ml\PerformanceForecaster`, which gained `run($actor, $channel)` and
  `delete($run, $channel)` — the run controller now calls `delete()` too — and
  `ModelGraduation` (`train` / `activate` / `revert`, also with `$channel`). Each is
  audited "… via assistant".
- **Confirmed:** `delete_performance_forecast` (the card says which run the page would show next) and
  `switch_forecast_model` (`own` — the newest model that passed its check — or `general`).
  `run_performance_forecast` and `train_forecast_model` run directly: a run is a new snapshot, and training only
  produces a candidate.
- Words are the page's (`App\Support\Ml\PredictionWording`).

## Permissions

`analytics.performance.view` (the overview & detail), `analytics.performance.manage`
(run / delete a forecast; train, switch to and switch back from the organisation's own
model). Built-in **HR Manager** gets both; Super Admin bypasses
all gates.

## Out of scope (this cut)

Scheduled/automatic re-forecasting, writing a forecast back onto the employee
record or the evaluation, an assistant capability, recalibrating the ranges from an
organisation's own track record, and reading the tenant's own rating bands in place of
60 / 80. There is one input, so there are no per-feature factors: the trajectory, the
range and the appraisal it rests on are the explanation.
