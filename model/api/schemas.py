"""Request/response contracts for the inference service."""

from __future__ import annotations

from typing import Any

from pydantic import BaseModel, Field

FeatureValue = float | int | str | bool | None


class Instance(BaseModel):
    """One subject to score: a caller-chosen reference plus whatever features are
    known. Missing features are imputed by the model pipeline."""

    ref: str = Field(..., description="Caller reference echoed back in the result (e.g. an employee id).")
    features: dict[str, FeatureValue] = Field(default_factory=dict)


class Variant(BaseModel):
    """Score with an organisation's own model instead of the reference one."""

    tenant: str = Field(..., description="The organisation's key, e.g. 'org-12'.")
    version: str = Field(..., description="The version /train returned for it.")


class PredictRequest(BaseModel):
    instances: list[Instance]
    variant: Variant | None = None


class Evidence(BaseModel):
    """What the data a model learned from shows for an answer (attrition): the share
    of people in the employee's band who left, and in the typical band."""

    rate: float
    people: int
    typical_rate: float | None = None
    typical_people: int | None = None
    overall_rate: float | None = None
    # Whether the data on its own points the way the model's contribution does; None
    # when the two bands leave at about the same rate.
    consistent: bool | None = None


class Factor(BaseModel):
    feature: str
    label: str
    # Exact Shapley contribution against the typical record (synapse_ml.explain), so
    # the typical record's score plus every factor is the score.
    impact: float  # promotion: readiness points; attrition: probability
    direction: str  # "up" | "down"
    # The employee's recorded value and the typical record's, in the ERP's units.
    value: FeatureValue = None
    typical: FeatureValue = None
    # Attrition: the survey band each falls in, and the data behind the reason.
    band: str | None = None
    typical_band: str | None = None
    evidence: Evidence | None = None
    # Attrition: what kind of fact it is ("structural", "development", "emotional" — the
    # person's own answers — or, for an organisation's own model, "compensation",
    # "career", "behavioural"), and for an indicator built from several inputs (whose
    # value is its level) the recorded inputs and the typical record's.
    group: str | None = None
    components: dict[str, FeatureValue] | None = None
    typical_components: dict[str, FeatureValue] | None = None


class OutlookPoint(BaseModel):
    rating: float
    score: float


class Outlook(BaseModel):
    """Promotion: readiness after the next appraisal, by the rating it gives."""

    points: list[OutlookPoint]
    # The lowest next rating that reaches each tier (None: no rating on the scale does).
    medium_from: float | None = None
    high_from: float | None = None
    # Readiness if the next appraisal repeats the latest one.
    same_again: float | None = None


class Scenario(BaseModel):
    """Attrition: the score the model gives the same record with one thing changed —
    "training" (into the next band), a quarterly answer at its best for staying (keyed
    by the answer, e.g. "job_security"), or for an organisation's own model
    "promotion", "regular", "pay_band" — or all of them ("together")."""

    key: str
    # The inputs the scenario overrides, and their new values.
    changes: dict[str, Any]
    score: float


class IndicatorEvidence(BaseModel):
    """The share who left at an indicator's level in the data the model learned from."""

    rate: float
    people: int
    overall_rate: float | None = None


class IndicatorReading(BaseModel):
    """Attrition: one reading of an emotional state (synapse_ml.attrition.indicators) —
    from the person's own quarterly answers (strain, from exhaustion, physical stress and
    work–life balance) or from their record (withdrawal, from absences and lateness)."""

    key: str
    # "emotional" (their own answers) or "behavioural" (read from the record).
    kind: str | None = None
    # Its level in words, and its place among the levels (0 = least).
    level: str
    rank: int
    # The level on the scale every reading shares: 0 none, 1 slight, 2 clear, 3 strong.
    strength: int | None = None
    # How the score reads it: "direct" (one of its inputs), "inputs" (through the
    # inputs it is built from) or "none".
    read: str
    # The risk points the score gives it — its inputs' Shapley values; None when unread.
    points: float | None = None
    inputs: dict[str, FeatureValue]
    evidence: IndicatorEvidence | None = None


class Interval(BaseModel):
    low: float
    high: float
    coverage: float  # share of outcomes the range is built to hold


class Result(BaseModel):
    ref: str
    # "scored", or "insufficient" when a required input was absent: nothing is guessed.
    status: str = "scored"
    missing: list[str] | None = None
    probability: float | None = None
    score: float | None = None
    tier: str | None = None
    # Which history the result rests on (promotion: "latest_appraisal" | "two_appraisals").
    basis: str | None = None
    factors: list[Factor] | None = None
    # The score of a typical record with the same history; it plus every factor's
    # impact (in score points) is this score.
    baseline: float | None = None
    outlook: Outlook | None = None
    scenarios: list[Scenario] | None = None
    indicators: list[IndicatorReading] | None = None
    # Regressors: the range the actual value is expected in, the band the point
    # forecast names, and the chance the actual lands in that band.
    interval: Interval | None = None
    band: str | None = None
    confidence: float | None = None
    # The chance the next rating lands in each band (they sum to 1).
    chances: dict[str, float] | None = None
    # Anything done to this instance's inputs (e.g. a value held at the trained range).
    warnings: list[str] = Field(default_factory=list)


class PredictResponse(BaseModel):
    model: str
    model_version: str | None = None
    results: list[Result]
    # About the request as a whole — e.g. inputs the model does not read.
    warnings: list[str] = Field(default_factory=list)
    # What every result is read against: the typical record, tier cuts, and for
    # attrition the leave rates of the data the model learned from.
    reference: dict[str, Any] | None = None


class ModelInfo(BaseModel):
    kind: str
    version: str | None = None
    feature_count: int
    metrics: dict[str, float | int | str | None]


class HealthResponse(BaseModel):
    status: str
    service: str
    models: dict[str, ModelInfo]


class TrainRow(BaseModel):
    """One labelled example from the organisation's own records."""

    group: str = Field(..., description="The employee the example belongs to; never split across a test.")
    features: dict[str, FeatureValue] = Field(default_factory=dict)
    # 1/0 for promotion (promoted before the next appraisal) and attrition (resigned
    # within the year); the next rating, 0–100, for performance.
    outcome: float
    # Performance: the review cycle of the rating being predicted.
    cycle: str | None = None


class TrainRequest(BaseModel):
    tenant: str
    rows: list[TrainRow]


class TrainResponse(BaseModel):
    model: str
    tenant: str
    # Whether it passed its check. Either way a model that could be fitted is stored
    # under ``version`` (null when none could be): one that "failed" is offered with
    # its findings, for the organisation to choose or not.
    verdict: str
    version: str | None = None
    # Plain-language sentences, one per check, written for the HR reader.
    findings: list[str]
    # The measure it was judged on, for the local model, the reference and knowing
    # nothing, and how often it came out ahead across resamples of the people.
    # (attrition: `signals` — which of the organisation's own signals were tried,
    # whether they were kept, and how the model did with and without them.)
    comparison: dict[str, Any]
    counts: dict[str, int]
