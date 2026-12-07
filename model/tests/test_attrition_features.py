"""The attrition feature contract (synapse_ml.attrition.features): exact ERP values must
land in the band a respondent would have ticked, every survey answer in its own, and the
model must read nothing about the employer or who the person is."""

from __future__ import annotations

import pandas as pd
import pytest

from synapse_ml.attrition import features, survey


@pytest.mark.parametrize(
    ("feature", "value", "band"),
    [
        ("tenure_years", 0.2, 0),
        ("tenure_years", 4.99, 0),   # "less than 5 years"
        ("tenure_years", 5.0, 1),
        ("tenure_years", 10.9, 1),   # "5 to 10 years" — whole years completed
        ("tenure_years", 11.0, 2),
        ("tenure_years", 16.0, 3),
        ("tenure_years", 40.0, 3),
        ("trainings_3y", 0, 0),
        ("trainings_3y", 1, 1),
        ("trainings_3y", 3, 1),
        ("trainings_3y", 4, 2),
        ("trainings_3y", 7, 3),
        ("job_security", 0, 0),
        ("job_security", 1, 1),
        ("exhaustion", 2, 2),
    ],
)
def test_erp_values_band_the_way_a_respondent_would_answer(feature, value, band):
    assert features.band_of(feature, value) == band


@pytest.mark.parametrize(
    ("feature", "vocabulary"),
    [
        ("tenure_years", {k: v for k, v in survey.TENURE_YEARS.items() if v < 16}),
        ("trainings_3y", survey.TRAININGS),
    ],
)
def test_every_answer_lands_in_its_own_band_in_order(feature, vocabulary):
    bands = [features.band_of(feature, v) for v in vocabulary.values()]

    assert bands == list(range(len(vocabulary)))
    assert len(features.BAND_LABELS[feature]) == len(features.BAND_EDGES[feature]) + 1


def test_the_long_tenures_share_one_band():
    assert {features.band_of("tenure_years", v) for v in survey.TENURE_YEARS.values() if v >= 16} == {3}


@pytest.mark.parametrize("feature", features.PULSE_INPUTS)
def test_every_quarterly_answer_is_its_own_band(feature):
    answers = features.PULSE[feature]["answers"]

    assert [features.band_of(feature, code) for code in range(len(answers))] == list(range(len(answers)))
    assert features.BAND_LABELS[feature] == answers


def test_exact_erp_values_encode_exactly_like_the_matching_survey_answers():
    prep = features.preprocessor().fit(survey.load()[0][features.FEATURES])
    answers = {key: 1 for key in features.PULSE_INPUTS}
    erp = pd.DataFrame([{"tenure_years": 4.2, "trainings_3y": 3, **answers}])
    answered = pd.DataFrame([{"tenure_years": 2.5, "trainings_3y": 2.0, **answers}])

    assert (prep.transform(erp[features.FEATURES]) == prep.transform(answered[features.FEATURES])).all()


def test_the_inputs_are_two_recorded_and_eight_answered():
    assert features.FEATURES == features.ERP_INPUTS + features.PULSE_INPUTS
    assert len(features.ERP_INPUTS) == 2 and len(features.PULSE_INPUTS) == 8
    assert set(features.PULSE) == set(features.PULSE_INPUTS)

    prep = features.preprocessor().fit(survey.load()[0][features.FEATURES])
    assert list(prep.feature_names_in_) == features.FEATURES


def test_nothing_about_the_employer_or_the_person_is_an_input():
    for name in ("sector", "department", "job_title", "monthly_salary", "gender", "age", "marital_status",
                 "academic_degree", "health_issues", "job_opportunities"):
        assert name not in features.FEATURES


def test_what_the_erp_records_but_no_question_matched_is_a_signal_not_an_input():
    for name in ("absences_90d", "lates_90d", "overtime_hours_90d", "years_since_promotion", "monthly_salary",
                 "months_since_recognition"):
        assert name in features.SIGNALS
        assert name not in features.FEATURES


def test_the_favourable_answer_went_with_less_leaving_than_the_least_favourable():
    tidy, _ = survey.load()
    for key, best in features.FAVOURABLE.items():
        worst = len(features.PULSE[key]["answers"]) - 1 - best
        rates = tidy.groupby(key)[survey.TARGET].mean()
        assert rates[best] < rates[worst], key
    assert "commitment" not in features.FAVOURABLE  # not something HR can change directly


def test_every_input_has_the_direction_the_survey_leans():
    # The constraint must never contradict the raw counts: the band with more of the
    # risk-raising end left more often than the opposite end.
    tidy, _ = survey.load()
    assert set(features.DIRECTION) == set(features.FEATURES)
    for feature, sign in features.DIRECTION.items():
        bands = tidy[feature].map(lambda v, f=feature: features.band_of(f, v))
        rates = tidy[survey.TARGET].groupby(bands).mean()
        low_end, high_end = rates.iloc[0], rates.iloc[-1]
        assert (high_end - low_end) * sign > 0, feature


def test_the_favourable_answer_is_the_end_its_direction_favours():
    for key, best in features.FAVOURABLE.items():
        top = len(features.PULSE[key]["answers"]) - 1
        assert best == (0 if features.DIRECTION[key] > 0 else top), key


def test_constraints_follow_the_columns_the_preprocessor_puts_out():
    assert features.constraints(features.preprocessor()) == [features.DIRECTION[f] for f in features.FEATURES]
    # A signal an organisation's own model reads, a composite, a candidate: left free.
    with_signal = features.constraints(features.preprocessor(signals=["absences_90d", "team_mood"]))
    assert with_signal[-2:] == [0, 0] and len(with_signal) == len(features.FEATURES) + 2
    strain = ["exhaustion", "physical_stress", "work_life_balance"]
    composite = features.constraints(features.preprocessor(indicators={"strain": strain}))
    assert composite[-1] == 0 and len(composite) == len(features.FEATURES) - len(strain) + 1
    assert features.constraints(features.preprocessor(extra=["recognition"]))[-1] == 0
