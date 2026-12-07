"""Readings of emotional states (synapse_ml.attrition.indicators): each level must follow
from the recorded inputs alone, never be guessed from a missing one; the general model
reads every emotional reading, through the answers it is built from, and none of the
behavioural ones."""

from __future__ import annotations

import numpy as np
import pytest

from synapse_ml.attrition import features, indicators, survey
from synapse_ml.attrition import model as models
from synapse_ml.explain import shapley

# ---- emotional: the person's own answers ---------------------------------------------------


@pytest.mark.parametrize(
    ("exhaustion", "stress", "balance", "level"),
    [
        (0, 0, 2, "Low"),       # never exhausted or stressed, balance easy: 0
        (1, 0, 2, "Low"),       # 1
        (1, 1, 2, "Moderate"),  # 2
        (0, 1, 0, "Moderate"),  # 1 + balance difficult (2) = 3
        (2, 1, 1, "High"),      # 4
        (2, 2, 1, "High"),      # 5
        (2, 2, 0, "Severe"),    # 6
    ],
)
def test_strain_adds_exhaustion_stress_and_how_hard_balance_is(exhaustion, stress, balance, level):
    record = {"exhaustion": exhaustion, "physical_stress": stress, "work_life_balance": balance}
    assert indicators.level_label("strain", record) == level


def test_strain_needs_all_three_answers():
    assert indicators.level_label("strain", {"exhaustion": 2, "physical_stress": 2}) is None
    assert indicators.level_label("strain", {"exhaustion": 2, "physical_stress": 2, "work_life_balance": np.nan}) is None


@pytest.mark.parametrize(
    ("key", "record", "level"),
    [
        ("job_insecurity", {"job_security": 1}, "Secure"),
        ("job_insecurity", {"job_security": 0}, "Insecure"),
        ("weak_commitment", {"commitment": 2}, "Strong"),
        ("weak_commitment", {"commitment": 0}, "Weak"),
        ("passed_over", {"deserved_promotion": 0}, "Passed over"),
        ("workplace_discomfort", {"environment_satisfaction": 0}, "Dissatisfied"),
        ("workplace_discomfort", {"environment_satisfaction": 1}, "Mixed"),
    ],
)
def test_single_answer_readings_turn_the_answer_round(key, record, level):
    assert indicators.level_label(key, record) == level


@pytest.mark.parametrize(
    ("trainings", "useful", "level"),
    [(2, 1, "Growing"), (8, 1, "Growing"), (2, 0, "Some"), (0, 1, "Some"), (0, 0, "Stalled")],
)
def test_stalled_growth_reads_training_received_and_whether_it_helped(trainings, useful, level):
    assert indicators.level_label("stalled_growth", {"trainings_3y": trainings, "training_useful": useful}) == level


@pytest.mark.parametrize(("levels", "strengths"), [(2, [0, 3]), (3, [0, 2, 3]), (4, [0, 1, 2, 3])])
def test_every_reading_shares_one_strength_scale(levels, strengths):
    indicator = next(i for i in indicators.CATALOGUE if len(i.levels) == levels)
    assert [indicator.strength(level) for level in range(levels)] == strengths


# ---- behavioural: what the record shows -----------------------------------------------------


@pytest.mark.parametrize(
    ("absences", "lates", "level"),
    [(0, 0, "None"), (1, 0, "Low"), (2, 2, "Low"), (4, 4, "Moderate"), (8, 0, "Moderate"), (8, 4, "High"), (40, 40, "High")],
)
def test_withdrawal_adds_the_two_attendance_bands(absences, lates, level):
    assert indicators.level_label("withdrawal", {"absences_90d": absences, "lates_90d": lates}) == level


def test_withdrawal_needs_both_counts():
    assert indicators.level_label("withdrawal", {"absences_90d": 12}) is None


@pytest.mark.parametrize(
    ("ever", "wait", "level"),
    [(1, 0.5, "Progressing"), (0, 0.5, "Not yet promoted"), (1, 4.0, "Plateaued"), (0, 4.0, "Stalled"), (1, 2.99, "Progressing")],
)
def test_career_stagnation_reads_promotion_and_the_wait(ever, wait, level):
    assert indicators.level_label("career_stagnation", {"ever_promoted": ever, "years_since_promotion": wait}) == level


@pytest.mark.parametrize(("overtime", "level"), [(0, "None"), (10, "Normal"), (25, "Normal"), (30, "High"), (80, "Very high")])
def test_workload_strain_reads_overtime(overtime, level):
    assert indicators.level_label("workload_strain", {"overtime_hours_90d": overtime}) == level


# ---- how a model reads them -----------------------------------------------------------------


def test_the_general_model_reads_every_emotional_reading_and_no_behavioural_one():
    players = {f: [f] for f in features.FEATURES}
    definitions = indicators.definitions(players)
    read = {d["key"]: d["read"] for d in definitions}

    assert {k for k, r in read.items() if r == "inputs"} == {i.key for i in indicators.CATALOGUE if i.kind == "emotional"}
    assert {k for k, r in read.items() if r == "none"} == {i.key for i in indicators.CATALOGUE if i.kind == "behavioural"}
    assert all(d["not_read"] and "own model" in d["not_read"] for d in definitions if d["read"] == "none")


def test_an_organisation_s_own_model_reads_the_signals_it_kept():
    players = {f: [f] for f in features.FEATURES + ["absences_90d", "lates_90d"]}

    assert indicators.status(indicators.BY_KEY["withdrawal"], players) == "inputs"
    assert indicators.not_read(indicators.BY_KEY["rest"], players, local=True).startswith("Your own model")


def test_a_reading_carries_its_strength_points_and_the_survey_s_rate():
    players = {f: [f] for f in features.FEATURES}
    evidence = {"overall_rate": 0.43, "indicators": {"strain": [{"band": "Severe", "people": 40, "left": 30, "rate": 0.75}]}}
    record = {"exhaustion": 2, "physical_stress": 2, "work_life_balance": 0, "job_security": 1, "absences_90d": 0,
              "lates_90d": 0}
    contributions = {"exhaustion": 6.0, "physical_stress": 3.04, "work_life_balance": 2.0, "job_security": -1.2}

    by_key = {r["key"]: r for r in indicators.readings(record, players, contributions, evidence)}

    assert by_key["strain"] == {
        "key": "strain", "kind": "emotional", "level": "Severe", "rank": 3, "strength": 3, "read": "inputs", "points": 11.0,
        "inputs": {"exhaustion": 2, "physical_stress": 2, "work_life_balance": 0},
        "evidence": {"rate": 0.75, "people": 40, "overall_rate": 0.43},
    }
    assert by_key["job_insecurity"]["level"] == "Secure" and by_key["job_insecurity"]["points"] == -1.2
    assert by_key["withdrawal"]["read"] == "none" and by_key["withdrawal"]["points"] is None
    assert by_key["withdrawal"]["kind"] == "behavioural"
    assert "weak_commitment" not in by_key  # not answered: no reading


# ---- on the survey ---------------------------------------------------------------------------


@pytest.fixture(scope="module")
def tidy():
    return survey.load()[0]


def test_every_emotional_reading_has_the_survey_s_leave_rate_at_each_level(tidy):
    table = indicators.profile(tidy[features.RECORDED_FEATURES], tidy[survey.TARGET])

    assert set(table) == {i.key for i in indicators.CATALOGUE if i.kind == "emotional"}
    for key, bands in table.items():
        assert sum(b["people"] for b in bands) == len(tidy), key


def test_more_strain_went_with_more_leaving(tidy):
    bands = indicators.profile(tidy[features.RECORDED_FEATURES], tidy[survey.TARGET])["strain"]
    assert bands[-1]["rate"] > bands[0]["rate"]


def test_a_composite_input_can_still_be_tried(tidy):
    strain = ["exhaustion", "physical_stress", "work_life_balance"]
    prep = features.preprocessor(indicators={"strain": strain}).fit(tidy[features.FEATURES])
    branches = {name: list(columns) for name, _, columns in prep.transformers_ if len(columns)}

    assert branches["strain"] == strain
    assert prep.transform(tidy[features.FEATURES]).shape[1] == len(features.FEATURES) - len(strain) + 1


def test_an_organisation_where_no_one_answered_still_fits(tidy):
    X = tidy[features.FEATURES].copy()
    X[features.PULSE_INPUTS] = np.nan
    fitted = models.fit(models.forest(), X, tidy[survey.TARGET])
    assert np.isfinite(fitted.predict_proba(X.head(3))).all()


def test_grouped_players_reveal_their_inputs_together():
    # The model reads a and b only through their mean: as one player they carry the
    # whole effect, and the decomposition still adds up.
    def predict(rows):
        return [(row["a"] + row["b"]) / 2 * 10 + row["c"] for row in rows]

    row, typical = {"a": 4.0, "b": 2.0, "c": 1.0}, {"a": 0.0, "b": 0.0, "c": 0.0}
    [(base, contributions)] = shapley([row], [["ab", "c"]], typical, predict, groups={"ab": ["a", "b"]})

    assert contributions == pytest.approx({"ab": 30.0, "c": 1.0})
    assert base + sum(contributions.values()) == pytest.approx(predict([row])[0])


def test_past_ten_players_the_values_are_sampled_and_still_add_up():
    names = [f"x{i}" for i in range(13)]
    row, typical = {n: float(i + 1) for i, n in enumerate(names)}, dict.fromkeys(names, 0.0)

    def predict(rows):
        return [sum(r[n] for n in names) + r["x0"] * r["x1"] for r in rows]

    [(base, contributions)] = shapley([row], [names], typical, predict)

    assert base + sum(contributions.values()) == pytest.approx(predict([row])[0])
    assert contributions["x5"] == pytest.approx(6.0)  # additive: exact even when sampled
    assert contributions["x0"] + contributions["x1"] == pytest.approx(1 + 2 + 2)
    assert shapley([row], [names], typical, predict) == shapley([row], [names], typical, predict)

