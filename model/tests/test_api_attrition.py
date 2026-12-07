"""The attrition model as the ERP reaches it: through the inference service.

Runs against the trained artifact (``artifacts/attrition/``, produced by executing
``notebooks/01_attrition_model.ipynb``). The artifact is git-ignored, so on a fresh
checkout these are skipped with a pointer to the notebook rather than failing.
"""

from __future__ import annotations

import json

import joblib
import pytest
from fastapi.testclient import TestClient

from api.main import app
from api.main import registry as service_registry
from api.registry import FACTOR_FLOOR, _baseline
from synapse_ml.attrition import features, survey
from synapse_ml.paths import ARTIFACTS_DIR

ARTIFACT = ARTIFACTS_DIR / "attrition" / "attrition_model.joblib"

pytestmark = pytest.mark.skipif(
    not ARTIFACT.exists(),
    reason="no trained attrition model — execute notebooks/01_attrition_model.ipynb first",
)

# Their quarterly answers, as the ERP stores and sends them (codes; features.PULSE):
# insecure, passed over, worn down and unhappy where they work — several answers less
# favourable than the typical respondent's — though their training helped.
ANSWERS = {
    "job_security": 0,
    "work_life_balance": 0,
    "exhaustion": 2,
    "physical_stress": 2,
    "commitment": 0,
    "deserved_promotion": 0,
    "environment_satisfaction": 0,
    "training_useful": 1,
}

# An employee as the Laravel AttritionFeatureMapper sends one: exact ERP figures, their
# latest quarterly answers, and the signals only an organisation's own model reads.
ERP_EMPLOYEE = {
    "tenure_years": 4.2,
    "trainings_3y": 3,
    **ANSWERS,
    "absences_90d": 3,
    "lates_90d": 2,
    "overtime_hours_90d": 7.25,
    "years_since_promotion": 4.2,
    "ever_promoted": 0,
    "monthly_salary": 18_500.0,
    "months_since_recognition": 14.0,
}

# The same person as the survey would have recorded them.
AS_SURVEY = {"tenure_years": 2.5, "trainings_3y": 2.0, **ANSWERS}


@pytest.fixture(scope="module")
def client():
    with TestClient(app) as test_client:  # runs the lifespan, loading the registry
        yield test_client


def predict(client: TestClient, *feature_sets: dict) -> list[dict]:
    response = client.post(
        "/predict/attrition",
        json={"instances": [{"ref": str(i), "features": f} for i, f in enumerate(feature_sets)]},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["model"] == "attrition"
    assert body["warnings"] == []  # the ERP's signals are expected, not unknown inputs
    return body["results"]


# ── The artifact ─────────────────────────────────────────────────────────────


def test_the_artifact_is_trained_on_exactly_the_contract():
    pipeline = joblib.load(ARTIFACT)

    assert list(pipeline.named_steps["prep"].feature_names_in_) == features.FEATURES

    contract = json.loads((ARTIFACT.parent / "feature_contract.json").read_text(encoding="utf-8"))
    assert contract["features"] == features.FEATURES
    assert contract["band_edges"] == {f: features.BAND_EDGES[f] for f in features.FEATURES}
    assert contract["pulse"] == features.PULSE


def test_the_metrics_record_an_honest_evaluation():
    metrics = json.loads((ARTIFACT.parent / "metrics.json").read_text(encoding="utf-8"))

    assert metrics["algorithm"] == "RandomForestClassifier"
    assert metrics["n_rows"] == len(survey.load()[0])
    for key in ("cv_roc_auc", "cv_pr_auc", "nested_cv_roc_auc", "permutation_p_value", "cross_sector_roc_auc",
                "unseen_roc_auc", "record_only_unseen_roc_auc", "ablation", "fairness"):
        assert key in metrics
    # Better than the prior-only baseline, or it should not be served at all; even with its
    # settings chosen inside each fold, and beyond chance.
    assert metrics["cv_roc_auc"] > metrics["comparison"]["Baseline (prior)"]
    assert metrics["nested_cv_roc_auc"] > metrics["comparison"]["Baseline (prior)"]
    assert metrics["permutation_p_value"] < 0.05
    # The quarterly answers are what make it worth having.
    assert metrics["unseen_roc_auc"] > metrics["record_only_unseen_roc_auc"]
    # Fit for any company: well above chance on every sector it was not trained on.
    assert metrics["cross_sector_min"] > 0.55
    # Held to its directions, no one's reasons point backwards; the free forest's would.
    assert metrics["directions"] == features.DIRECTION
    assert metrics["backwards_reasons"]["Random Forest, monotone"] == 0
    assert metrics["unconstrained_cv_roc_auc"] >= metrics["cv_roc_auc"]


# ── Serving ──────────────────────────────────────────────────────────────────


def test_health_lists_the_attrition_model(client):
    body = client.get("/health").json()

    assert "attrition" in body["models"]
    info = body["models"]["attrition"]
    assert info["kind"] == "classifier"
    assert info["feature_count"] == len(features.FEATURES)
    assert info["version"].startswith("RandomForestClassifier@")
    assert "cv_roc_auc" in info["metrics"]


def test_a_full_record_scores_with_a_tier(client):
    [result] = predict(client, ERP_EMPLOYEE)

    assert 0.0 <= result["probability"] <= 1.0
    assert result["score"] == pytest.approx(result["probability"] * 100, abs=0.05)
    assert result["tier"] in {"low", "medium", "high"}


def test_exact_erp_figures_score_exactly_like_the_matching_survey_answers(client):
    erp, surveyed = predict(client, ERP_EMPLOYEE, AS_SURVEY)

    assert erp["probability"] == pytest.approx(surveyed["probability"], abs=1e-12)


def test_someone_who_has_not_answered_is_scored_on_their_record(client):
    record = {k: v for k, v in ERP_EMPLOYEE.items() if k not in ANSWERS}
    [result] = predict(client, record)

    assert 0.0 <= result["probability"] <= 1.0
    assert {f["feature"] for f in result["factors"] or []} <= set(features.ERP_INPUTS)


def test_no_one_is_called_stable_or_high_risk_before_they_have_answered(client):
    records = [{"tenure_years": t, "trainings_3y": n} for t in (0.2, 3, 7, 12, 20, 35) for n in (0, 1, 4, 9, 25)]
    results = predict(client, *records)

    assert {r["tier"] for r in results} == {"medium"}


def test_an_empty_record_still_scores(client):
    [result] = predict(client, {})

    assert result["tier"] in {"low", "medium", "high"}


def test_extreme_values_stay_in_the_outermost_band(client):
    # 40 years is still "16 years or more"; 30 programmes still "7 or more".
    long, top_band = predict(client, {**ERP_EMPLOYEE, "tenure_years": 40, "trainings_3y": 30},
                             {**ERP_EMPLOYEE, "tenure_years": 18, "trainings_3y": 8})

    assert long["probability"] == pytest.approx(top_band["probability"], abs=1e-12)


def test_the_signals_the_erp_sends_change_nothing_in_the_general_model(client):
    quiet, loud = predict(client, {**ERP_EMPLOYEE, "absences_90d": 0, "overtime_hours_90d": 0},
                          {**ERP_EMPLOYEE, "absences_90d": 20, "overtime_hours_90d": 150})

    assert quiet["probability"] == loud["probability"]
    assert all(f["feature"] in features.FEATURES for f in loud["factors"] or [])


def test_scores_sit_on_the_scale_the_tiers_are_cut_on():
    # Both outcomes weighted equally: averaged per outcome, the scores centre near 0.5
    # rather than carrying the survey's own share who left.
    pipeline = joblib.load(ARTIFACT)
    tidy, _ = survey.load()
    scores = pipeline.predict_proba(tidy[features.FEATURES])[:, 1]
    left = tidy[survey.TARGET] == 1

    assert scores[left].mean() > scores[~left].mean()
    assert (scores[left].mean() + scores[~left].mean()) / 2 == pytest.approx(0.5, abs=0.05)


def test_refs_are_echoed_in_order_for_a_batch(client):
    results = predict(client, ERP_EMPLOYEE, AS_SURVEY, {}, ERP_EMPLOYEE)

    assert [r["ref"] for r in results] == ["0", "1", "2", "3"]


# ── Explanations ─────────────────────────────────────────────────────────────


def test_factors_explain_only_what_was_recorded(client):
    # Only exhaustion is sent: everything else is imputed to its typical value, so
    # nothing else can be offered as a reason.
    [result] = predict(client, {"exhaustion": 2})

    assert [f["feature"] for f in result["factors"] or []] in (["exhaustion"], [])


def test_factors_carry_labels_a_direction_and_a_group(client):
    [result] = predict(client, ERP_EMPLOYEE)
    players = service_registry.get("attrition").players

    assert result["factors"]
    for factor in result["factors"]:
        assert factor["feature"] in players
        assert factor["label"] == features.FEATURE_LABELS[factor["feature"]]
        assert factor["direction"] == ("up" if factor["impact"] >= 0 else "down")
        assert factor["group"] == features.FEATURE_GROUPS[factor["feature"]]
        assert abs(factor["impact"]) >= FACTOR_FLOOR


def test_the_emotional_readings_split_the_score_between_them(client):
    # 4.2 years is in the typical tenure band, so tenure moves nothing; every other input
    # belongs to exactly one emotional reading, so their points add up to the score.
    [result] = predict(client, ERP_EMPLOYEE)
    readings = {r["key"]: r for r in result["indicators"]}
    read = [r for r in readings.values() if r["read"] == "inputs"]

    assert {r["key"] for r in read} == {"strain", "job_insecurity", "weak_commitment", "passed_over",
                                        "workplace_discomfort", "stalled_growth"}
    assert all(r["kind"] == "emotional" for r in read)
    assert result["baseline"] + sum(r["points"] for r in read) == pytest.approx(result["score"], abs=0.5)
    # The behavioural readings are shown, never counted.
    assert readings["withdrawal"]["kind"] == "behavioural"
    assert readings["withdrawal"]["read"] == "none" and readings["withdrawal"]["points"] is None


def test_each_reading_says_how_strong_it_is(client):
    [result] = predict(client, ERP_EMPLOYEE)
    by_key = {r["key"]: r for r in result["indicators"]}

    assert by_key["job_insecurity"]["level"] == "Insecure" and by_key["job_insecurity"]["strength"] == 3
    assert by_key["passed_over"]["level"] == "Passed over"
    assert by_key["strain"]["evidence"]["people"] > 0


def test_what_could_help_is_offered_only_where_it_applies(client):
    [result] = predict(client, ERP_EMPLOYEE)
    scenarios = {s["key"]: s for s in result["scenarios"]}

    # Insecure, passed over, exhausted: each could change. Already found training useful.
    assert {"job_security", "deserved_promotion", "exhaustion", "training"} <= set(scenarios)
    assert "training_useful" not in scenarios and "commitment" not in scenarios
    assert scenarios["training"]["changes"] == {"trainings_3y": 4.0}
    assert scenarios["job_security"]["changes"] == {"job_security": 1}
    assert "together" in scenarios


def test_feeling_secure_and_rested_lowers_the_score_of_this_employee(client):
    [result] = predict(client, ERP_EMPLOYEE)
    scenarios = {s["key"]: s["score"] for s in result["scenarios"]}

    assert scenarios["together"] < result["score"]
    # Held to its directions, no change towards the favourable answer can raise it.
    assert all(score <= result["score"] + 1e-9 for score in scenarios.values())


def test_every_reason_points_the_way_its_answer_leans(client):
    [result] = predict(client, ERP_EMPLOYEE)

    assert result["factors"] and result["score"] > result["baseline"]
    for factor in result["factors"]:
        typical, value = factor["typical"], factor["value"]
        expected = features.DIRECTION[factor["feature"]] * (features.band_of(factor["feature"], value)
                                                             - features.band_of(factor["feature"], typical))
        assert (factor["impact"] > 0) == (expected > 0), factor


def test_a_typical_employee_has_no_drivers(client):
    typical = _baseline(service_registry.get("attrition"))
    [result] = predict(client, {k: (v.item() if hasattr(v, "item") else v) for k, v in typical.items()})

    assert result["factors"] in (None, [])


# ── Failure modes ────────────────────────────────────────────────────────────


def test_an_empty_batch_is_rejected(client):
    assert client.post("/predict/attrition", json={"instances": []}).status_code == 422


def test_an_unknown_model_is_a_404(client):
    assert client.post("/predict/flight", json={"instances": [{"ref": "1", "features": {}}]}).status_code == 404
