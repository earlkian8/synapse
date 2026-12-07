"""The attrition model's feature contract — what it takes, in what units, and how each
value is banded.

The general model learned from the Saudi Employee Attrition survey (1,190 people across
fifteen sectors; :mod:`.survey`) and reads only what describes a **person's experience
of their job**, never the employer: nothing about the sector, the department, the job
title, the currency pay is in, or who the person is. That is what makes it usable by
any company — and it was checked: trained without a sector and tested on that sector,
it ranks people about as well as on the sectors it saw (notebook §6).

Its ten inputs come from two places:

* **The ERP records two** — tenure (years with the organisation) and the training
  programmes completed in the last three years — in their natural units. The pipeline
  bands them with the survey's own edges, so 4.2 years scores exactly like the answer
  "less than 5 years".
* **The person answers eight**, once a quarter, at the end of their check-in
  (``CheckInPulse`` in the ERP): the survey's own questions, with its own answers,
  coded as below. Each is an emotional state the research on leaving names — strain,
  insecurity, commitment, felt fairness. Someone who has not answered them recently
  is scored on their record alone, and their result says so.

Everything else the ERP records — attendance, overtime, promotions, pay, team climate,
leave, recognition — the survey never asked, so the general model cannot learn it. The
ERP still sends it (``SIGNALS``): it is what the behavioural readings are made of, and
what an organisation's own model can learn from once it graduates
(:mod:`synapse_ml.local`).
"""

from __future__ import annotations

import numpy as np

# ---- the general model's inputs ---------------------------------------------------------

# Recorded by the ERP.
ERP_INPUTS = ["tenure_years", "trainings_3y"]

# Answered by the person once a quarter, coded as the survey's answers are (``PULSE``).
PULSE_INPUTS = [
    "job_security",
    "work_life_balance",
    "exhaustion",
    "physical_stress",
    "commitment",
    "deserved_promotion",
    "environment_satisfaction",
    "training_useful",
]

# Each quarterly question: the survey's wording (its question number) and its answers,
# least to most of the thing asked, so an answer's code is its index. The ERP stores and
# sends exactly these codes; ``server/app/Support/CheckIns/CheckInPulseQuestions.php``
# asks them in the same words.
PULSE: dict[str, dict] = {
    "job_security": {
        "question": 30, "prompt": "Do you feel job security and job stability here?",
        "answers": ["No", "Yes"],
    },
    "work_life_balance": {
        "question": 27, "prompt": "How easy is it to balance your work life and your personal life?",
        "answers": ["Difficult", "Medium", "Easy"],
    },
    "exhaustion": {
        "question": 29, "prompt": "Have you been feeling psychological exhaustion, or mental or emotional "
        "fatigue, from constant job stress?",
        "answers": ["No", "Sometimes", "Yes"],
    },
    "physical_stress": {
        "question": 28, "prompt": "Have you been feeling physically stressed by physically demanding tasks at work?",
        "answers": ["No", "Sometimes", "Yes"],
    },
    "commitment": {
        "question": 24, "prompt": "How strong is your emotional commitment to this organisation — wanting it to "
        "succeed, and wanting to contribute?",
        "answers": ["Low", "Medium", "High"],
    },
    "deserved_promotion": {
        "question": 18, "prompt": "Are you getting the promotion you deserve here?",
        "answers": ["No", "Yes"],
    },
    "environment_satisfaction": {
        "question": 32, "prompt": "How satisfied are you with your work environment — the people around you, the "
        "facilities, the space itself?",
        "answers": ["Low", "Medium", "High"],
    },
    "training_useful": {
        "question": 20, "prompt": "Have you benefited from the training the organisation has given you?",
        "answers": ["No", "Yes"],
    },
}

# Band edges in each feature's own unit. ``np.digitize(value, edges)`` returns the band:
# ``edges[i-1] <= value < edges[i]``. Durations follow how people state them (whole
# years completed: 10.9 years is "5 to 10 years"); counts put their edge half-way
# between whole numbers; a quarterly answer is its own band (edges between the codes).
BAND_EDGES: dict[str, list[float]] = {
    "tenure_years": [5.0, 11.0, 16.0],
    "trainings_3y": [0.5, 3.5, 6.5],
    **{key: [i + 0.5 for i in range(len(spec["answers"]) - 1)] for key, spec in PULSE.items()},
    # Recorded by the ERP, but not inputs of the general model: the bands the
    # behavioural readings (``.indicators``) and the evidence read them in.
    "years_since_promotion": [1.0, 3.0, 6.0],
    "ever_promoted": [0.5],
    "monthly_salary": [15_000.0, 25_000.0, 40_000.0, 60_000.0],
    "overtime_hours_90d": [0.5, 10.5, 25.5, 50.5, 100.5],
    "absences_90d": [0.5, 2.5, 5.5, 10.5],
    "lates_90d": [0.5, 2.5, 5.5, 10.5],
}

# A human label for each band, in order. The survey merged nothing below 16 years; the
# few who had been with one employer longer (48 of 1,190, none of whom left) share a band.
BAND_LABELS: dict[str, list[str]] = {
    "tenure_years": ["< 5 yrs", "5–10 yrs", "11–15 yrs", "16+ yrs"],
    "trainings_3y": ["none", "1–3", "4–6", "7+"],
    **{key: list(spec["answers"]) for key, spec in PULSE.items()},
    "years_since_promotion": ["< 1 yr", "1–2 yrs", "3–5 yrs", "> 5 yrs"],
    "ever_promoted": ["never", "yes"],
    "monthly_salary": ["< ₱15k", "₱15k–25k", "₱25k–40k", "₱40k–60k", "₱60k+"],
    "overtime_hours_90d": ["none", "1–10 h", "11–25 h", "26–50 h", "51–100 h", "> 100 h"],
    "absences_90d": ["none", "1–2 days", "3–5 days", "6–10 days", "> 10 days"],
    "lates_90d": ["none", "1–2 times", "3–5 times", "6–10 times", "> 10 times"],
}

FEATURE_LABELS = {
    "tenure_years": "Tenure",
    "trainings_3y": "Training programmes (last 3 years)",
    "job_security": "Feels their job is secure",
    "work_life_balance": "Work–life balance",
    "exhaustion": "Mental or emotional exhaustion",
    "physical_stress": "Physical stress",
    "commitment": "Commitment to the organisation",
    "deserved_promotion": "Getting the promotion they deserve",
    "environment_satisfaction": "Satisfaction with the work environment",
    "training_useful": "Benefits from training",
    # recorded by the ERP; signals and readings
    "years_since_promotion": "Time since last promotion",
    "ever_promoted": "Ever promoted",
    "monthly_salary": "Monthly salary",
    "overtime_hours_90d": "Overtime (last 90 days)",
    "absences_90d": "Absences (last 90 days)",
    "lates_90d": "Late arrivals (last 90 days)",
    "withdrawal": "Withdrawal (absences and lateness)",
    "team_mood": "Team mood (check-ins)",
    "team_engagement": "Team engagement (check-ins)",
    "team_leave_thoughts": "Team thinking of leaving (check-ins)",
    "months_since_recognition": "Time since last recognition",
    "leave_days_365d": "Leave taken (last 12 months)",
}

# Composite inputs the pipeline builds from several others: indicator -> its inputs.
# The general model has none. Notebook §5 tried reading exhaustion, physical stress and
# work–life balance together as one "strain" input, and the score was less accurate
# than with the three answers read on their own, so they stay three inputs (and the
# strain reading, :mod:`.indicators`, is read through them).
INDICATORS: dict[str, list[str]] = {}

# Recorded by the ERP and stored with every score, but no survey question matched them,
# so the general model cannot read them. An organisation's own model can
# (synapse_ml.local): it is fitted with them and keeps them only when they make it more
# accurate on that organisation's records. Each in the unit the ERP sends:
#   team_mood            the department's latest shown check-in mood, 1–5
#   team_engagement      its UWES-3 engagement, 0–6
#   team_leave_thoughts  the share of it who often or always think of leaving, 0–1
#   months_since_recognition  since the latest award or kudos (never: the tenure)
#   leave_days_365d      approved leave taken over the last year
#   absences_90d, lates_90d, overtime_hours_90d  attendance over the last 90 days
#   years_since_promotion, ever_promoted          the promotion history
#   monthly_salary       basic pay, in the organisation's own currency
SIGNALS = [
    "team_mood", "team_engagement", "team_leave_thoughts", "months_since_recognition", "leave_days_365d",
    "absences_90d", "lates_90d", "overtime_hours_90d", "years_since_promotion", "ever_promoted", "monthly_salary",
]

# Bands to read a signal's evidence in (an organisation's own records), for the signals
# ``BAND_EDGES`` does not already band.
SIGNAL_EDGES: dict[str, list[float]] = {
    "team_mood": [2.5, 3.25, 4.0],
    "team_engagement": [2.0, 3.0, 4.0],
    "team_leave_thoughts": [0.1, 0.25, 0.4],
    "months_since_recognition": [6.0, 12.0, 24.0],
    "leave_days_365d": [0.5, 5.0, 10.0],
}
SIGNAL_LABELS: dict[str, list[str]] = {
    "team_mood": ["low (< 2.5)", "strained (2.5–3.2)", "steady (3.25–3.9)", "good (4+)"],
    "team_engagement": ["< 2 of 6", "2–2.9", "3–3.9", "4+ of 6"],
    "team_leave_thoughts": ["< 10%", "10–24%", "25–39%", "40%+"],
    "months_since_recognition": ["< 6 mos", "6–11 mos", "1–2 yrs", "> 2 yrs"],
    "leave_days_365d": ["none", "1–4 days", "5–9 days", "10+ days"],
}

# What kind of fact each reason is, for the screens that group them. "emotional" is how
# a person says they feel (the quarterly answers); "behavioural" is what their record
# shows that research reads as a sign of how they feel.
FEATURE_GROUPS = {
    "tenure_years": "structural",
    "trainings_3y": "development",
    "training_useful": "development",
    "job_security": "emotional",
    "work_life_balance": "emotional",
    "exhaustion": "emotional",
    "physical_stress": "emotional",
    "commitment": "emotional",
    "deserved_promotion": "emotional",
    "environment_satisfaction": "emotional",
    "monthly_salary": "compensation",
    "years_since_promotion": "career",
    "ever_promoted": "career",
    "withdrawal": "behavioural",
    "absences_90d": "behavioural",
    "lates_90d": "behavioural",
    "overtime_hours_90d": "behavioural",
    "team_mood": "behavioural",
    "team_engagement": "behavioural",
    "team_leave_thoughts": "behavioural",
    "months_since_recognition": "behavioural",
    "leave_days_365d": "behavioural",
}
GROUP_LABELS = {
    "structural": "Structural",
    "development": "Development",
    "compensation": "Compensation",
    "career": "Career",
    "emotional": "Emotional (their own answers)",
    "behavioural": "Behavioural (read from the record)",
}

# What the survey asked that the model does not read, and why (notebook §2 and §5). The
# contract carries this so the reasons travel with the model.
EXCLUDED = {
    "job_opportunities": "other job offers: nearly the outcome itself, and not something people tell their employer",
    "recognition": "added nothing once the other answers were in (notebook §5); awards and kudos are a behavioural reading",
    "job_satisfaction": "added nothing once the other answers were in (notebook §5)",
    "involvement": "added nothing once the other answers were in (notebook §5)",
    "job_support": "added nothing once the other answers were in (notebook §5)",
    "pay_satisfaction": "added nothing once the other answers were in (notebook §5)",
    "monthly_salary": "pay in Saudi riyals, with no signal; a model for any company cannot read one currency",
    "allowances, bonus, medical_insurance, overtime, overtime_pay": "the employer's pay and benefits package, not the "
    "person's experience of the job; little or no signal",
    "sector, department, job_title": "describe the employer, not the person: a model for any company cannot read them",
    "gender, age, marital_status, academic_degree, health_issues": "who a person is: never used",
    "distance_to_work, business_travel": "circumstances the ERP does not record",
}

CATEGORICAL_FEATURES: list[str] = []
NUMERIC_FEATURES = ERP_INPUTS + PULSE_INPUTS
FEATURES = NUMERIC_FEATURES + CATEGORICAL_FEATURES  # the model's inputs, as the ERP sends them
RECORDED_FEATURES = list(FEATURES)  # every survey answer the training table encodes
INDICATOR_INPUTS = [f for inputs in INDICATORS.values() for f in inputs]
DIRECT_FEATURES = [f for f in NUMERIC_FEATURES if f not in INDICATOR_INPUTS]  # numbers read as they are

# Which way each input may move the score, and the model is held to it (notebook §4):
# +1, a higher value never lowers the score; -1, it never raises it. In the survey's
# raw counts every input leans this way, but answers interact: among people who felt
# insecure, those who were exhausted left a little *less* often than those who were
# sometimes exhausted, and an unconstrained forest learns that. Explained to HR it would
# read "often exhausted — lowers the risk", and "feeling rested" would raise a score.
# Held to these directions, a less favourable answer can only add to a score, so every
# reason points the way its evidence does and every "what could help" can only help.
DIRECTION = {
    "tenure_years": -1,
    "trainings_3y": -1,
    "job_security": -1,
    "work_life_balance": -1,
    "exhaustion": 1,
    "physical_stress": 1,
    "commitment": -1,
    "deserved_promotion": -1,
    "environment_satisfaction": -1,
    "training_useful": -1,
}

# The answer HR would work towards on each quarterly question, and so what a "what could
# help" scenario sets it to: the end of the scale its direction favours — "No" for
# exhaustion and physical stress, the top answer for the rest. Commitment is not
# offered: it is not something HR can change directly.
FAVOURABLE = {
    key: 0 if DIRECTION[key] > 0 else len(spec["answers"]) - 1
    for key, spec in PULSE.items()
    if key != "commitment"
}

# Tier cut-points on the score scale (the inference service applies the same), twelve
# points either side of the even point, 0.5 (notebook §9). Out of fold: below 0.38, one
# in ten left; from 0.62, nearly two in three, against 43% overall. And on tenure and
# training alone every score lies between them, so someone who has not answered the
# quarterly questions is never called stable or high risk: only their answers can say.
TIER_CUTS = {"low_below": 0.38, "medium_below": 0.62}


def band_of(feature: str, value: float) -> int:
    """The band a raw value falls in — what the pipeline's banding step computes."""
    return int(np.digitize([value], BAND_EDGES[feature])[0])


def preprocessor(scale: bool = False, numeric: list[str] | None = None, indicators: bool = True,
                 extra: list[str] | None = None, signals: list[str] | None = None):
    """The preprocessing every candidate model shares.

    Numeric: impute the median (a person who has not answered the quarterly questions,
    or whose training was never recorded, is read as typical), band each column with
    its own edges, optionally standardise for linear models. Indicators
    (``INDICATORS``; none in the general model): impute and band their inputs the same
    way, standardise the bands and average them into one column. Categorical (none in
    the general model): one-hot, ignoring values not seen in training.

    ``numeric`` overrides the numeric inputs (the notebook's ablations); ``indicators``
    and ``extra`` let a candidate composite or an already-numeric column be tried
    (notebook §5); ``signals`` names the ``SIGNALS`` an organisation's own model reads,
    imputed and passed through, each one input of its own. Built from stock
    scikit-learn/NumPy callables only, so a fitted pipeline unpickles anywhere without
    importing this package. The branch names (``num``, one per indicator, ``extra``,
    ``signals``, ``cat``) are part of the serving contract: the inference service reads
    an indicator's branch as one input.
    """
    from sklearn.compose import ColumnTransformer
    from sklearn.impute import SimpleImputer
    from sklearn.pipeline import Pipeline
    from sklearn.preprocessing import FunctionTransformer, OneHotEncoder, StandardScaler

    numeric = NUMERIC_FEATURES if numeric is None else numeric
    composites = INDICATORS if indicators is True else (indicators or {})
    derived = {name: inputs for name, inputs in composites.items() if set(inputs) <= set(numeric)}
    direct = [f for f in numeric if not any(f in inputs for inputs in derived.values())]

    def banding(names: list[str]):
        return ColumnTransformer(
            [
                (name, FunctionTransformer(np.digitize, kw_args={"bins": np.asarray(BAND_EDGES[name])}, feature_names_out="one-to-one"), [i])
                for i, name in enumerate(names)
            ],
            verbose_feature_names_out=False,
        )

    # ``keep_empty_features``: a column nobody recorded (an organisation where no one has
    # answered the quarterly questions yet) stays in place as a constant rather than
    # being dropped, which would shift every column after it out from under its edges.
    def impute(strategy: str = "median"):
        return SimpleImputer(strategy=strategy, keep_empty_features=True)

    numeric_steps = [("impute", impute()), ("band", banding(direct))]
    if scale:
        numeric_steps.append(("scale", StandardScaler()))
    branches = [("num", Pipeline(numeric_steps), direct)]

    for name, inputs in derived.items():
        steps = [
            ("impute", impute()),
            ("band", banding(inputs)),
            ("standardise", StandardScaler()),
            ("combine", FunctionTransformer(np.mean, kw_args={"axis": 1, "keepdims": True})),
        ]
        if scale:
            steps.append(("scale", StandardScaler()))
        branches.append((name, Pipeline(steps), inputs))

    for branch, columns in (("extra", extra), ("signals", signals)):
        if columns:
            steps = [("impute", impute())] + ([("scale", StandardScaler())] if scale else [])
            branches.append((branch, Pipeline(steps), columns))

    if CATEGORICAL_FEATURES:
        categorical_steps = [("impute", impute("most_frequent")),
                             ("ohe", OneHotEncoder(handle_unknown="ignore", sparse_output=False))]
        branches.append(("cat", Pipeline(categorical_steps), CATEGORICAL_FEATURES))
    return ColumnTransformer(branches)


def constraints(prep) -> list[int]:
    """The monotonic constraint of every column ``prep`` (an unfitted
    :func:`preprocessor`) puts out, in order: each input its ``DIRECTION``; a composite,
    a candidate under trial or a signal an organisation's own model reads, none — their
    direction is the data's to find."""
    out: list[int] = []
    for name, _, columns in prep.transformers:
        if name == "num":
            out += [DIRECTION.get(c, 0) for c in columns]
        elif name in ("extra", "signals"):
            out += [0] * len(columns)
        elif name == "cat":
            raise ValueError("monotonic constraints are not defined for one-hot columns")
        else:  # an indicator composite: its inputs averaged into one column
            out.append(0)
    return out


def feature_contract(X) -> dict:
    """The serving contract written next to the model (``feature_contract.json``)."""
    return {
        "features": FEATURES,
        "numeric": NUMERIC_FEATURES,
        "categorical": CATEGORICAL_FEATURES,
        "categorical_levels": {col: sorted(X[col].dropna().unique().tolist()) for col in CATEGORICAL_FEATURES},
        "erp_inputs": ERP_INPUTS,
        "pulse_inputs": PULSE_INPUTS,
        "pulse": PULSE,
        "excluded": EXCLUDED,
        "signals": SIGNALS,
        "indicators": {name: {"inputs": inputs, "combined": "mean of the standardised bands, equal weights"}
                       for name, inputs in INDICATORS.items()},
        "groups": FEATURE_GROUPS,
        "directions": DIRECTION,
        "band_edges": {f: BAND_EDGES[f] for f in NUMERIC_FEATURES},
        "band_labels": {f: BAND_LABELS[f] for f in NUMERIC_FEATURES},
        "labels": {f: FEATURE_LABELS[f] for f in FEATURES},
        "tiers": TIER_CUTS,
        "training_window_years": 3,
    }
