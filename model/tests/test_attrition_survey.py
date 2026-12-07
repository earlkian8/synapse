"""Survey cleaning and encoding (synapse_ml.attrition.survey)."""

from __future__ import annotations

import pandas as pd
import pytest

from synapse_ml.attrition import survey
from synapse_ml.attrition.features import PULSE, RECORDED_FEATURES


@pytest.fixture(scope="module")
def raw():
    return survey.load_raw()


@pytest.fixture(scope="module")
def cleaned(raw):
    return survey.clean(raw)


def _row(raw: pd.DataFrame, **overrides) -> pd.DataFrame:
    row = raw.iloc[[0]].copy()
    for column, value in overrides.items():
        row[column] = value
    return row


# ── The real data ────────────────────────────────────────────────────────────


def test_every_dropped_row_is_accounted_for(cleaned):
    tidy, report = cleaned

    assert sum(report.raw_rows.values()) == report.kept + sum(report.dropped.values())
    assert report.kept == len(tidy) == 1190
    assert report.positives == int(tidy[survey.TARGET].sum()) == 514


def test_every_answer_the_model_reads_is_encoded(cleaned):
    tidy, _ = cleaned

    assert tidy[RECORDED_FEATURES].notna().all().all()
    assert set(tidy[survey.TARGET]) == {0, 1}


def test_quarterly_answers_are_coded_by_their_place_among_the_answers(cleaned):
    tidy, _ = cleaned

    for key, spec in PULSE.items():
        assert set(tidy[key]) == set(range(len(spec["answers"]))), key


def test_the_employer_is_kept_for_audit_but_not_encoded(cleaned):
    tidy, _ = cleaned

    assert {"sector", "sector_group", "department", "reference", "pattern"} <= set(tidy.columns)
    assert not {"gender", "age", "marital_status", "salary_answer", "job_title"} & set(tidy.columns)


def test_small_sectors_are_pooled(cleaned):
    tidy, _ = cleaned
    counts = tidy["sector_group"].value_counts()

    assert (counts >= survey.MIN_SECTOR).all()
    assert survey.OTHER_SECTOR in counts


def test_the_perceptions_left_out_are_encoded_for_the_comparison(cleaned):
    tidy, _ = cleaned

    assert set(survey.CANDIDATES) <= set(tidy.columns)
    assert tidy[list(survey.CANDIDATES)].notna().all().all()


# ── The rules, on constructed rows ───────────────────────────────────────────


def test_a_response_submitted_twice_is_kept_once(raw):
    twice = pd.concat([_row(raw), _row(raw, id=999_999)], ignore_index=True)
    tidy, report = survey.clean(twice)

    assert len(tidy) == 1
    assert report.dropped == {"the same response twice (all 34 answers identical)": 1}


def test_a_row_without_an_outcome_is_dropped(raw):
    tidy, report = survey.clean(pd.concat([_row(raw), _row(raw, id=2, attrition="")], ignore_index=True))

    assert len(tidy) == 1
    assert report.dropped == {"no outcome recorded": 1}


def test_an_unknown_answer_stops_the_load(raw):
    with pytest.raises(ValueError, match="unrecognised answers in exhaustion_answer"):
        survey.clean(_row(raw, exhaustion_answer="Often"))


def test_the_workbook_spelling_is_read_as_the_survey_spells_it(raw):
    tidy, _ = survey.clean(_row(raw, exhaustion_answer="Sometime"))

    assert tidy.loc[0, "exhaustion"] == 1


@pytest.mark.parametrize(
    ("value", "expected"),
    [
        ("‏From 1 to 3 training programs", "From 1 to 3 training programs"),
        ("From 7  training programs to more", "From 7 training programs to more"),
        ("From 5000 to 10000 S.R�", "From 5000 to 10000 S.R"),
        ("21 to 30\xa0", "21 to 30"),
        (float("nan"), ""),
    ],
)
def test_invisible_marks_and_stray_spaces_are_removed(value, expected):
    assert survey.text(value) == expected


def test_tenure_answers_encode_inside_their_own_band():
    from synapse_ml.attrition.features import band_of

    assert band_of("tenure_years", survey.TENURE_YEARS["Less than 5 years"]) == 0
    assert band_of("tenure_years", survey.TENURE_YEARS["From 5 to 10 years"]) == 1
    assert band_of("tenure_years", survey.TENURE_YEARS["From 11 to 15 years"]) == 2
