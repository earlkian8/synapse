"""Why a score is what it is: the guarantees the HR screens' explanations rest on.

- Exact Shapley contributions add up: the typical record's score plus every
  contribution is the score, so the page's walk from "a typical employee" to this
  one is the model's own arithmetic.
- Only recorded facts are reasons; an input at its typical value contributes nothing.
- Attrition reasons carry what the survey shows for the employee's band and the
  typical one; promotion carries what the next appraisal would do; a forecast carries
  the chance of every band.
"""

from __future__ import annotations

import numpy as np
import pandas as pd
import pytest
from fastapi.testclient import TestClient

from api.main import app
from api.main import registry as service_registry
from api.registry import FACTOR_FLOOR, _baseline
from synapse_ml.attrition import evidence, indicators
from synapse_ml.attrition.features import FAVOURABLE
from synapse_ml.attrition.features import FEATURES as ATTRITION_FEATURES
from synapse_ml.explain import shapley
from synapse_ml.paths import ARTIFACTS_DIR
from synapse_ml.performance.model import PerformanceForecastModel
from synapse_ml.promotion.model import PromotionReadinessModel

ATTRITION = ARTIFACTS_DIR / "attrition" / "attrition_model.joblib"
needs_attrition = pytest.mark.skipif(
    not ATTRITION.exists(), reason="no trained attrition model — execute notebooks/01_attrition_model.ipynb first"
)

# A new hire, untrained, strained and insecure, as the ERP sends them: two recorded
# figures, their latest quarterly answers (codes), and two signals.
ERP_EMPLOYEE = {
    "tenure_years": 1.9,
    "trainings_3y": 0,
    "job_security": 0,
    "work_life_balance": 0,
    "exhaustion": 2,
    "physical_stress": 2,
    "commitment": 1,
    "deserved_promotion": 0,
    "environment_satisfaction": 1,
    "training_useful": 0,
    "absences_90d": 7,
    "lates_90d": 0,
}


# ---- the Shapley computation itself ------------------------------------------------------


def test_shapley_values_of_a_linear_score_are_its_terms():
    weights = {"a": 2.0, "b": -3.0, "c": 0.5}
    typical = {"a": 1.0, "b": 1.0, "c": 1.0}

    def predict(rows):
        return [sum(weights[k] * row[k] for k in weights) for row in rows]

    [(base, contributions)] = shapley([{"a": 4.0, "b": 2.0, "c": 1.0}], [["a", "b", "c"]], typical, predict)

    assert base == pytest.approx(-0.5)
    assert contributions == pytest.approx({"a": 6.0, "b": -3.0, "c": 0.0})


def test_shapley_values_add_up_and_split_an_interaction_evenly():
    def predict(rows):
        return [row["a"] * row["b"] + row["c"] ** 2 for row in rows]

    row = {"a": 3.0, "b": 2.0, "c": 4.0}
    typical = {"a": 0.0, "b": 0.0, "c": 1.0}
    [(base, contributions)] = shapley([row], [["a", "b", "c"]], typical, predict)

    assert base + sum(contributions.values()) == pytest.approx(predict([row])[0])
    # a·b is zero unless both are revealed: the two share it equally.
    assert contributions["a"] == pytest.approx(contributions["b"]) == pytest.approx(3.0)


def test_an_input_left_out_is_never_a_reason_and_keeps_its_value():
    def predict(rows):
        return [row["a"] + row["b"] for row in rows]

    [(base, contributions)] = shapley([{"a": 5.0, "b": 9.0}], [["a"]], {"a": 1.0, "b": 0.0}, predict)

    assert set(contributions) == {"a"}
    assert base == pytest.approx(10.0)  # b stays the row's own


# ---- attrition: survey evidence ---------------------------------------------------------


def test_the_evidence_table_counts_who_left_per_band():
    X = pd.DataFrame(
        {
            "absences_90d": [0, 0, 1, 2, 7, 8],
            "job_security": [1, 1, 1, 0, 0, 1],
        }
    )
    table = evidence.profile(X, [0, 1, 0, 0, 1, 1], source="survey")

    assert table["people"] == 6 and table["left"] == 3 and table["overall_rate"] == 0.5
    assert table["features"]["absences_90d"] == [
        {"band": "none", "people": 2, "left": 1, "rate": 0.5},
        {"band": "1–2 days", "people": 2, "left": 0, "rate": 0.0},
        {"band": "6–10 days", "people": 2, "left": 2, "rate": 1.0},
    ]
    assert table["features"]["job_security"] == [
        {"band": "No", "people": 2, "left": 1, "rate": 0.5},
        {"band": "Yes", "people": 4, "left": 2, "rate": 0.5},
    ]


def test_evidence_says_whether_the_data_points_the_way_the_model_does():
    table = evidence.profile(pd.DataFrame({"absences_90d": [0, 0, 7, 7]}), [0, 0, 1, 1], source="survey")

    raises = evidence.describe(table, "absences_90d", 7, 0, contribution=12.0)
    assert raises["rate"] == 1.0 and raises["typical_rate"] == 0.0 and raises["consistent"] is True
    assert evidence.describe(table, "absences_90d", 7, 0, contribution=-4.0)["consistent"] is False
    assert evidence.describe(None, "absences_90d", 7, 0, contribution=1.0) is None


@pytest.fixture(scope="module")
def client():
    with TestClient(app) as test_client:
        yield test_client


@needs_attrition
def test_attrition_contributions_add_up_to_the_score():
    model = service_registry.get("attrition")
    typical = _baseline(model)
    rows = model.frame([ERP_EMPLOYEE]).to_dict("records")
    names = [[f for f in model.features if f in typical]]

    [(base, contributions)] = shapley(
        rows, names, typical, lambda batch: model.pipeline.predict_proba(model.frame(batch))[:, 1] * 100
    )
    score = model.pipeline.predict_proba(model.frame([ERP_EMPLOYEE]))[0, 1] * 100

    assert base + sum(contributions.values()) == pytest.approx(score, abs=1e-9)


@needs_attrition
def test_attrition_reasons_carry_values_bands_and_survey_evidence(client):
    response = client.post("/predict/attrition", json={"instances": [{"ref": "1", "features": ERP_EMPLOYEE}]})
    body = response.json()
    [result] = body["results"]

    assert result["baseline"] == body["reference"]["baseline"]
    shown = sum(f["impact"] for f in result["factors"]) * 100
    # Only effects under the floor are left out of the list.
    hidden = len(ATTRITION_FEATURES) * FACTOR_FLOOR * 100
    assert abs(result["baseline"] + shown - result["score"]) <= hidden

    assert result["factors"]
    for factor in result["factors"]:
        assert factor["feature"] in ATTRITION_FEATURES
        assert factor["value"] == pytest.approx(ERP_EMPLOYEE[factor["feature"]])
        assert factor["band"] == evidence.band_label(factor["feature"], factor["value"])
        assert factor["band"] != factor["typical_band"]  # the typical band moves nothing
        assert 0 <= factor["evidence"]["rate"] <= 1 and factor["evidence"]["people"] > 0


@needs_attrition
def test_an_answer_reason_names_the_survey_s_answer_and_its_group(client):
    [result] = client.post("/predict/attrition", json={"instances": [{"ref": "1", "features": ERP_EMPLOYEE}]}).json()["results"]
    by_feature = {f["feature"]: f for f in result["factors"]}

    assert by_feature["work_life_balance"]["band"] == "Difficult" and by_feature["work_life_balance"]["direction"] == "up"
    assert by_feature["work_life_balance"]["typical_band"] == "Medium"
    assert by_feature["work_life_balance"]["group"] == "emotional"
    assert by_feature["work_life_balance"]["evidence"]["consistent"] is True


@needs_attrition
def test_a_strained_insecure_new_hire_scores_above_the_typical_employee(client):
    [result] = client.post("/predict/attrition", json={"instances": [{"ref": "1", "features": ERP_EMPLOYEE}]}).json()["results"]

    assert result["score"] > result["baseline"]
    # Every answer less favourable than the typical one adds to the score, never takes away.
    assert all(f["direction"] == "up" for f in result["factors"]), result["factors"]


@needs_attrition
def test_each_result_reads_its_emotional_states_and_its_behaviour(client):
    record = {**ERP_EMPLOYEE, "overtime_hours_90d": 40}
    [result] = client.post("/predict/attrition", json={"instances": [{"ref": "1", "features": record}]}).json()["results"]
    by_key = {r["key"]: r for r in result["indicators"]}

    assert by_key["strain"]["level"] == "Severe" and by_key["strain"]["read"] == "inputs"
    assert by_key["strain"]["points"] == pytest.approx(
        sum(f["impact"] * 100 for f in result["factors"] if f["feature"] in ("exhaustion", "physical_stress", "work_life_balance")),
        abs=FACTOR_FLOOR * 100 * 3 + 0.1,
    )
    assert by_key["stalled_growth"]["level"] == "Stalled"
    # Not read by the score: a reading with no points, and the record that places it.
    assert by_key["workload_strain"]["read"] == "none" and by_key["workload_strain"]["points"] is None
    assert by_key["workload_strain"]["level"] == "High" and by_key["workload_strain"]["inputs"] == {"overtime_hours_90d": 40}
    assert by_key["withdrawal"]["kind"] == "behavioural" and by_key["withdrawal"]["read"] == "none"


@needs_attrition
def test_nothing_on_record_reads_no_indicator(client):
    [result] = client.post("/predict/attrition", json={"instances": [{"ref": "1", "features": {}}]}).json()["results"]
    assert result["indicators"] is None


@needs_attrition
def test_the_attrition_reference_states_the_typical_employee_and_the_survey(client):
    response = client.post("/predict/attrition", json={"instances": [{"ref": "1", "features": {}}]})
    body = response.json()
    reference = body["reference"]

    assert body["results"][0]["score"] == pytest.approx(reference["baseline"], abs=0.1)
    assert reference["tiers"] == {"medium_from": 38.0, "high_from": 62.0}
    assert set(reference["typical"]) == set(ATTRITION_FEATURES)
    if reference["evidence"] is not None:  # written by `python -m synapse_ml.attrition.evidence`
        assert reference["evidence"]["source"] == "survey"
        assert set(reference["evidence"]["features"]) == set(ATTRITION_FEATURES)
        # The survey holds what the survey asked: not what only an organisation's records hold.
        assert set(reference["evidence"]["indicators"]) == {i.key for i in indicators.CATALOGUE if not i.own_records}
    assert [d["key"] for d in reference["indicators"]] == [i.key for i in indicators.CATALOGUE]
    read = {d["key"]: d["read"] for d in reference["indicators"]}
    assert read["strain"] == "inputs" and read["withdrawal"] == "none"


# ---- attrition: what the model would score with one thing changed -------------------------


@needs_attrition
def test_each_scenario_is_the_model_s_own_score_for_the_changed_record():
    model = service_registry.get("attrition")
    [scenarios] = service_registry.scenarios(model, [ERP_EMPLOYEE])

    adverse = [k for k, best in FAVOURABLE.items() if ERP_EMPLOYEE[k] != best]
    assert [s["key"] for s in scenarios] == ["training", *adverse, "together"]
    for scenario in scenarios:
        _, [direct] = service_registry.score(model, [{**ERP_EMPLOYEE, **scenario["changes"]}])
        assert scenario["score"] == pytest.approx(direct)

    by_key = {s["key"]: s["changes"] for s in scenarios}
    assert by_key["training"] == {"trainings_3y": 1.0}  # into the next band: none → one
    assert by_key["exhaustion"] == {"exhaustion": 0} and by_key["job_security"] == {"job_security": 1}
    assert by_key["together"] == {k: v for key in ["training", *adverse] for k, v in by_key[key].items()}


@needs_attrition
def test_only_changes_that_apply_to_the_record_are_scored():
    model = service_registry.get("attrition")
    settled = {"trainings_3y": 9, **FAVOURABLE, "commitment": 0}
    one_change = {"trainings_3y": 9, **FAVOURABLE, "job_security": 0}

    [settled_scenarios, one, nothing_recorded] = service_registry.scenarios(model, [settled, one_change, {}])

    # Trained to the top band, every answer already the one HR would work towards, and
    # commitment is not something HR can change directly: nothing to offer.
    assert settled_scenarios == []
    # One change: no "together".
    assert [s["key"] for s in one] == ["job_security"]
    # A scenario never rests on an imputed value.
    assert nothing_recorded == []


@needs_attrition
def test_the_service_returns_the_scenarios_with_each_result(client):
    response = client.post("/predict/attrition", json={"instances": [{"ref": "1", "features": ERP_EMPLOYEE}, {"ref": "2", "features": {}}]})
    [employee, empty] = response.json()["results"]

    assert {"training", "job_security", "together"} <= {s["key"] for s in employee["scenarios"]}
    assert all(0 <= s["score"] <= 100 for s in employee["scenarios"])
    assert empty["scenarios"] is None


# ---- promotion: additive reasons and the next appraisal ----------------------------------


def promotion_workforce(n: int = 20_000, seed: int = 0) -> tuple[pd.DataFrame, pd.Series]:
    rng = np.random.default_rng(seed)
    latest = np.clip(rng.normal(70, 14, n), 40, 100)
    change = np.clip(rng.normal(2, 6, n), -22, 25)
    logit = -3.0 + 0.035 * (latest - 70) + 0.25 * (change - 2)
    promoted = rng.random(n) < 1 / (1 + np.exp(-logit))
    return pd.DataFrame({"rating_latest": latest, "rating_change": change}), pd.Series(promoted.astype(int))


@pytest.fixture(scope="module")
def promotion():
    X, y = promotion_workforce()
    return PromotionReadinessModel().fit(X, y)


def test_promotion_reasons_add_up_from_a_typical_record(promotion):
    records = [{"rating_latest": r, "rating_change": c} for r in (55, 72, 91) for c in (-8, 3, 12)] + [{"rating_latest": 80}]
    for record, result in zip(records, promotion.assess(records), strict=True):
        hidden = sum(1 for name in record if name not in {f["feature"] for f in result["factors"]})
        assert abs(result["baseline"] + sum(f["impact"] for f in result["factors"]) - result["score"]) <= hidden + 0.15
        for factor in result["factors"]:
            assert factor["value"] == pytest.approx(record[factor["feature"]])
            assert factor["typical"] == pytest.approx(promotion.typical[factor["feature"]], abs=0.01)


def test_the_outlook_rises_with_the_next_rating_and_names_where_tiers_start(promotion):
    [result] = promotion.assess([{"rating_latest": 72.0, "rating_change": 1.0}])
    outlook = result["outlook"]
    scores = [point["score"] for point in outlook["points"]]

    assert outlook["points"][0]["rating"] == 40.0 and outlook["points"][-1]["rating"] == 100.0
    assert all(b >= a for a, b in zip(scores, scores[1:]))
    assert outlook["medium_from"] <= outlook["high_from"]
    [at_high] = promotion.assess([{"rating_latest": outlook["high_from"], "rating_change": outlook["high_from"] - 72.0}])
    assert at_high["tier"] == "high"

    [repeat] = promotion.assess([{"rating_latest": 72.0, "rating_change": 0.0}])
    assert outlook["same_again"] == repeat["score"]


def test_a_one_appraisal_record_gets_an_outlook_too(promotion):
    [result] = promotion.assess([{"rating_latest": 66.0}])
    assert result["basis"] == "latest_appraisal" and result["outlook"]["points"]


def test_the_promotion_reference_places_the_tiers_on_the_score(promotion):
    reference = promotion.reference()
    assert reference["base_rate"] == pytest.approx(promotion.base_rate, abs=1e-4)
    assert reference["tier_scores"]["medium"] < reference["tier_scores"]["high"]
    assert set(reference["typical"]) == {"rating_latest", "rating_change"}


# ---- performance: every band's chance, and the curve ------------------------------------


@pytest.fixture(scope="module")
def performance():
    rng = np.random.default_rng(0)
    latest = np.clip(rng.normal(68, 14, 40_000), 40, 100)
    nxt = np.clip(latest + 2 + rng.normal(0, 6, len(latest)), 40, 100)
    return PerformanceForecastModel().fit(pd.DataFrame({"rating_latest": latest}), pd.Series(nxt))


def test_band_chances_sum_to_one_and_name_the_confidence(performance):
    for result in performance.assess([{"rating_latest": r} for r in (45, 59, 61, 79, 95)]):
        assert sum(result["chances"].values()) == pytest.approx(1.0, abs=0.002)
        assert result["chances"][result["band"]] == pytest.approx(result["confidence"], abs=0.001)


def test_the_reference_curve_is_monotone_and_holds_its_range(performance):
    curve = performance.reference()["curve"]
    forecasts = [point["forecast"] for point in curve]

    assert all(b >= a for a, b in zip(forecasts, forecasts[1:]))
    assert all(point["low"] <= point["forecast"] <= point["high"] for point in curve)
    assert performance.reference()["bands"] == {"below": 60.0, "on_track": 80.0}


# ---- attrition: the signals only an organisation's own records hold (ADR 0102) ------------


@needs_attrition
def test_the_general_model_ignores_the_signals_without_a_warning_but_reads_them_as_indicators(client):
    record = {**ERP_EMPLOYEE, "team_mood": 2.4, "team_engagement": 2.1, "team_leave_thoughts": 0.42,
              "months_since_recognition": 30, "leave_days_365d": 0, "years_since_promotion": 1.9, "ever_promoted": 0,
              "monthly_salary": 18_000.0, "overtime_hours_90d": 12.5}
    plain, with_signals = client.post("/predict/attrition", json={"instances": [
        {"ref": "1", "features": ERP_EMPLOYEE}, {"ref": "2", "features": record}]}).json()["results"]
    body = client.post("/predict/attrition", json={"instances": [{"ref": "2", "features": record}]}).json()

    assert body["warnings"] == []
    assert with_signals["score"] == plain["score"]  # the general model cannot read them
    by_key = {r["key"]: r for r in with_signals["indicators"]}
    assert by_key["team_mood"]["level"] == "Low" and by_key["team_mood"]["read"] == "none"
    assert by_key["recognition_gap"]["level"] == "Over two years"
    assert by_key["rest"]["level"] == "None taken" and by_key["rest"]["points"] is None
    assert by_key["career_stagnation"]["level"] == "Not yet promoted"
    definitions = {d["key"]: d for d in body["reference"]["indicators"]}
    assert "never asked it" in definitions["team_mood"]["not_read"]
