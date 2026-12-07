# Synapse HR-ERP — Machine Learning Models

The three **Predictive Workforce Analytics** models behind the HR app, and the FastAPI
service that serves them to Laravel. Each task uses a deliberately chosen algorithm
(rationale in the git-ignored `MODEL-JUSTIFICATION.md`):

| Notebook | Algorithm | Task | Target | Dataset (`data/raw/`) |
|---|---|---|---|---|
| `01_attrition_model` | **Random Forest**, held to each input's direction (monotone) | Attrition-risk scoring | `left` | `saudi-attrition/Original Dataset of Employee Attrition.xlsx` |
| `02_performance_model` | **Gradient Boosting** (monotone) + conformal intervals | Next-appraisal forecast (0–100, with range and band confidence) | next `performance_score` | `employee_promotion_prediction.csv` |
| `03_promotion_model` | **Logistic Regression** (calibrated, one submodel per history pattern) | Promotion-readiness scoring | `promoted` | `employee_promotion_prediction.csv` |

## Layout

```
model/
├── api/                  FastAPI inference service — serves artifacts/ to Laravel
├── synapse_ml/           the library shared by notebooks, tests and the service
│   ├── paths.py          every directory, defined once
│   ├── runs.py           logged runs + artifact persistence
│   ├── attrition/        the attrition model
│   │   ├── survey.py     load, merge and clean the surveys
│   │   ├── features.py   the feature contract and shared preprocessor
│   │   ├── indicators.py behavioural indicators of emotional states (withdrawal, …)
│   │   ├── evidence.py   the survey's leave rates by band and indicator level
│   │   ├── model.py      the candidate models and the chosen one
│   │   └── evaluation.py repeated grouped CV, unseen splits, nested CV, permutation test
│   ├── appraisal/        what the two appraisal models share
│   │   ├── reference.py  load and validate the reference workforce
│   │   ├── inputs.py     read a live record against a contract (absent ≠ zero; clip + note)
│   │   └── patterns.py   one submodel per history pattern — never a guessed input
│   ├── promotion/        features.py · model.py · evaluation.py
│   ├── performance/      features.py · model.py · evaluation.py
│   └── local/            an organisation's own models: training.py (fit + check) · store.py
├── notebooks/            the narrative: explore, evaluate, persist (generated)
├── scripts/
│   └── build_notebooks.py  generates notebooks/ from one reviewable definition
├── tests/                pytest
├── data/                 raw/ · processed/ · archive/ — git-ignored, see data/README.md
├── artifacts/            trained pipelines, metrics, plots — generated, git-ignored
├── logs/                 one log per run + a rolling log per model — generated, git-ignored
├── pyproject.toml        tool configuration (pytest)
└── requirements.txt      pinned dependencies
```

Notebooks hold the story; logic they need lives in `synapse_ml/`, where it is tested.

## Setup

Built and tested on **CPython 3.14**. The virtual environment lives inside this folder.

```bash
# from model/
py -3.14 -m venv .venv
.venv/Scripts/python.exe -m pip install --upgrade pip
.venv/Scripts/python.exe -m pip install -r requirements.txt

# register the kernel so Jupyter can use this venv
.venv/Scripts/python.exe -m ipykernel install --user \
    --name synapse-venv --display-name "Python (synapse .venv)"
```

Place the datasets as described in `data/README.md`.

## Common tasks

All commands run from `model/`.

| Task | Command |
|---|---|
| Train a model (headless) | `.venv/Scripts/python.exe -m nbconvert --to notebook --execute --inplace notebooks/01_attrition_model.ipynb` |
| Explore interactively | `.venv/Scripts/jupyter.exe lab`, kernel **"Python (synapse .venv)"** |
| Serve the models | `.venv/Scripts/python.exe -m api` → http://127.0.0.1:8001 (see `api/README.md`) |
| Run the tests | `.venv/Scripts/python.exe -m pytest` |
| Rebuild the merged survey dataset | `.venv/Scripts/python.exe -m synapse_ml.attrition.survey` |
| Regenerate the notebooks | `.venv/Scripts/python.exe scripts/build_notebooks.py` |

The inference service serves whichever artifacts exist, so train a model before expecting
the service to list it. `tests/test_api_attrition.py` is skipped (with a pointer) until the
attrition notebook has been executed once.

## Runs, logs and artifacts

Every notebook opens a logged run first (`run = sm.start_run("<model>")`), which writes:

- `logs/<model>_<timestamp>.log` — an immutable record of that run;
- `logs/<model>.log` — a rolling history across runs;
- `artifacts/<model>/` — `<model>_model.joblib` (the fitted scikit-learn `Pipeline`,
  preprocessing included), `metrics.json`, and the evaluation plots. The attrition model
  also writes `feature_contract.json`: its inputs, units, band edges and tiers.
- `artifacts/attrition/evidence.json` — the survey's leave rate at every answer and every
  behavioural-indicator level, as aggregates only, which the service attaches to each
  attrition reason and reading. The notebook writes it beside the model; on its own,
  `python -m synapse_ml.attrition.evidence` (from `model/`) rewrites it.

Every score the service returns is explained by exact Shapley values against a typical
record (`synapse_ml/explain.py`; ADR 0098): the typical record's score (`baseline`) plus
every factor is the score.
Each attrition result also carries `scenarios` (ADRs 0099, 0115): the score of the same
record with more training, or one quarterly answer at its best for staying (and, for an
organisation's own model that reads them, a promotion now, regular employment or a raise
into the next pay band), and all that apply together — one more batched `predict`, only on inputs the caller recorded.

Library versions, data shapes, CV scores and artifact paths are all logged, so the full
story of a run survives a dead kernel or cleared outputs.

## The attrition model

Trained on the **Saudi Employee Attrition survey** (1,191 responses from seven sectors;
1,190 after one exact duplicate, 514 of whom left), cleaned by
`synapse_ml/attrition/survey.py`. It is meant for any company, not one market
(`../docs/decisions/0115-attrition-reads-how-people-say-the-job-feels.md`):

- **Ten inputs.** Two are recorded by the ERP: `tenure_years`, and `trainings_3y`
  (training programmes completed in three years). Eight are asked in the ERP's
  check-in once a quarter, in the survey's words (`features.PULSE`;
  `tests/test_pulse_parity.py` holds the server to them).
- **Not read.** Pay (one currency, no signal), the employer (sector, department, job
  title), who a person is, and other job offers (close to the outcome itself). Five
  more answers added nothing once these were in (notebook §5).
- **Monotone.** Each input is held to its direction (`features.DIRECTION`), so a less
  favourable answer never lowers a score. That costs 0.035 ROC-AUC against the
  unconstrained forest, which gave 80% of people a reason pointing against its own
  evidence (notebook §4).
- **Readings** (`synapse_ml/attrition/indicators.py`): six emotional readings from the
  answers, and six behavioural readings from the record, which only an organisation's
  own model can learn (ADRs 0101, 0102).
- **Results.**
  - ROC-AUC 0.703 in 10× repeated grouped cross-validation; 0.703 on unseen splits and
    in nested CV.
  - Permutation p = 0.01.
  - Leave-one-sector-out: 0.58 to 0.83.
  - Tenure and training alone: 0.666.
  - Tiers at 0.38 / 0.62, so someone with no answers always reads *At watch*.
  - The fairness check (§11) is reported, not hidden.

See also `../docs/decisions/0043-attrition-risk-trained-on-the-attrition-surveys.md`
for the design the model sits in.

## The performance and promotion models

Both are trained on the reference workforce (`employee_promotion_prediction.csv`, 100,000
rows), **re-expressed in the few inputs the ERP actually records** — the previous models
read 40 columns, most of which the ERP never has, and scored live employees on imputed
guesses. See `../docs/decisions/0045-performance-and-promotion-models-that-can-be-relied-on.md`.

- **Inputs.** Promotion: the latest completed appraisal's attainment (`overall_percent`)
  and its change on the previous one. Performance: the latest completed appraisal before
  the forecast period. Every other column was measured and is absent for a stated reason
  (notebook §2–3): most add nothing; department, overtime and time since promotion add a
  little and are excluded on purpose.
- **No guessed inputs.** A record with one appraisal is scored by a submodel fitted
  without the change (`appraisal/patterns.py`); a record with none is declined
  (`status: insufficient`). Filling the gap with a median invents an improvement — the
  strongest promotion signal — and costs calibration tenfold where the record is thin.
- **Reliable numbers.** Promotion probabilities are calibrated (ECE 0.004) and tiered by
  lift over the base rate; the forecast carries a conformal range (80 % held out, in every
  region of the scale) and a confidence that is the chance its band is right.
- **Tested guarantees.** Monotonicity (a better record never scores worse), determinism,
  batch/single parity, calibration, coverage, and the on-disk contract matching the model
  (`tests/test_promotion_model.py`, `tests/test_performance_model.py`,
  `tests/test_api_served.py`).
- **Leakage.** The forecast never reads the forecast period's own appraisal; the old
  model's same-appraisal inputs (manager rating, KPI attainment) are gone. The promotion
  model never saw `salary_increase_percent`.

## Models trained on an organisation's own records (model graduation)

Each surface's model can also be fitted on one organisation's history, sent by Laravel
through `POST /train/{model}` once its graduation checklist is met (ADR 0046).
`synapse_ml/local/training.py` fits the **same model class and contract** as the
reference model — so the result serves through the same pages — and offers it only if,
out of fold on that organisation's own people, it beats both the reference model and
knowing nothing in at least 90 % of 1,000 resamples of the people. Passing models are
stored per organisation under `artifacts/local/`; the ERP switches to one only when
someone decides to. Tests: `tests/test_local_training.py` (synthetic organisations with
and without a real pattern) and `tests/test_api_local.py`.
