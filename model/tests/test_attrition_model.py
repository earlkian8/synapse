"""The attrition model (synapse_ml.attrition.model): fitted the way it is served, it
must be repeatable and must rank by the answers, never by chance."""

from __future__ import annotations

import numpy as np
import pytest
from sklearn.base import clone

from synapse_ml.attrition import features, survey
from synapse_ml.attrition import model as models


@pytest.fixture(scope="module")
def data():
    tidy, _ = survey.load()
    return tidy[features.FEATURES], tidy[survey.TARGET]


def test_the_chosen_model_is_one_of_the_candidates():
    assert models.CHOSEN in models.candidates()


def test_two_fits_on_the_same_rows_score_identically(data):
    X, y = data
    first = models.fit(models.forest(), X, y).predict_proba(X)
    second = models.fit(models.forest(), X, y).predict_proba(X)

    assert np.array_equal(first, second)


def test_fit_weighs_both_outcomes_equally(data):
    # Unweighted, scores carry the survey's own share who left (43%), not an even scale.
    X, y = data
    weighted = models.fit(models.forest(), X, y).predict_proba(X)[:, 1]
    unweighted = models.forest().fit(X, y).predict_proba(X)[:, 1]

    assert weighted.mean() > unweighted.mean()


def test_every_candidate_fits_and_scores_a_probability(data):
    X, y = data
    for name, pipeline in models.candidates().items():
        scores = models.fit(clone(pipeline), X, y).predict_proba(X.head(5))[:, 1]
        assert ((scores >= 0) & (scores <= 1)).all(), name


def test_someone_who_answered_nothing_is_read_on_their_record_alone(data):
    X, y = data
    fitted = models.fit(models.forest(), X, y)
    record = X.head(1).copy()
    blank = record.copy()
    blank[features.PULSE_INPUTS] = np.nan

    # Unanswered questions are imputed to the typical answer, never read as "No".
    typical = fitted.named_steps["prep"].named_transformers_["num"].named_steps["impute"].statistics_
    filled = blank.fillna(dict(zip(features.NUMERIC_FEATURES, typical, strict=True)))
    assert fitted.predict_proba(blank)[0, 1] == fitted.predict_proba(filled)[0, 1]


def test_a_less_favourable_answer_never_lowers_anyone_s_score(data):
    # Every person in the survey, every input moved one band towards its risk-raising
    # end: no score may fall. This is what keeps every reason pointing the way its
    # evidence does (features.DIRECTION).
    X, y = data
    fitted = models.fit(models.forest(), X, y)
    before = fitted.predict_proba(X)[:, 1]
    for feature, sign in features.DIRECTION.items():
        edges = features.BAND_EDGES[feature]
        representative = [edges[0] - 1, *[(a + b) / 2 for a, b in zip(edges, edges[1:])], edges[-1] + 1]
        band = X[feature].map(lambda v, f=feature: features.band_of(f, v))
        moved = X.copy()
        moved[feature] = (band + sign).clip(0, len(edges)).map(lambda b: representative[b])
        after = fitted.predict_proba(moved)[:, 1]
        assert (after >= before - 1e-12).all(), feature


def test_the_unconstrained_forest_is_kept_as_a_candidate_to_show_the_cost():
    unconstrained = models.candidates()["Random Forest, unconstrained"].named_steps["clf"]
    assert unconstrained.monotonic_cst is None
    assert models.forest().named_steps["clf"].monotonic_cst == [features.DIRECTION[f] for f in features.FEATURES]


def test_strain_and_insecurity_raise_the_score(data):
    X, y = data
    fitted = models.fit(models.forest(), X, y)
    calm = {"tenure_years": 7.5, "trainings_3y": 5, "job_security": 1, "work_life_balance": 2, "exhaustion": 0,
            "physical_stress": 0, "commitment": 2, "deserved_promotion": 1, "environment_satisfaction": 2,
            "training_useful": 1}
    strained = {**calm, "job_security": 0, "work_life_balance": 0, "exhaustion": 2, "physical_stress": 2}
    frame = X.head(0).reindex(range(2))
    frame.loc[0], frame.loc[1] = [calm[f] for f in features.FEATURES], [strained[f] for f in features.FEATURES]

    low, high = fitted.predict_proba(frame)[:, 1]
    assert high > low + 0.1
