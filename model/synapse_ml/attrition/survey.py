"""Load and clean the Saudi Employee Attrition survey into the model's training table.

``data/raw/saudi-attrition/Original Dataset of Employee Attrition.xlsx`` holds 1,191
answers to a 34-question online survey of employees in Saudi Arabia, in Arabic and
English (``Online Survey Questions.docx`` beside it), each about the organisation the
person last left — or, for someone who never left one, the one they work for. Its
``Attrition`` column says which. The archive's other two workbooks are the authors'
model-ready encodings; only the original is read here, so every decision below is
ours and stated. This module is the single source of truth for them:

* **Who is kept.** Everyone with a recorded outcome. A response repeated in every
  answer (all 34) is one person submitting twice and is kept once.
* **What is read.** Only what describes the person's experience of their job (the
  ``.features`` contract): tenure and training received, which the ERP records, and
  eight answers about how the job felt, which the ERP asks in a quarterly check-in.
  The sector, department and job title are kept for audit and for the cross-sector
  check (``sector_group``), never as inputs; pay in riyals, benefits and anything
  about who a person is are not read at all.
* **Candidates.** The perceptions the survey asked that the model was *not* built on
  (recognition, satisfaction, involvement, support, pay satisfaction, other offers)
  are encoded too (``CANDIDATES``), so notebook §5 can show what each added — the
  ones left out are left out on evidence.
* **Encoding.** A banded answer becomes a representative value in the ERP's unit
  (years, programmes); :mod:`.features` bands it back inside the pipeline. A
  quarterly-question answer becomes its code — its place among the answers, least to
  most of the thing asked (``features.PULSE``).
* **Grouping.** Every row gets a ``pattern`` id from all of its answers, so
  evaluation keeps identical answer sets on one side of every split.

Run ``python -m synapse_ml.attrition.survey`` to (re)write the cleaned dataset.
"""

from __future__ import annotations

import hashlib
import re
import unicodedata
from dataclasses import dataclass, field
from pathlib import Path

import numpy as np
import pandas as pd

from ..paths import PROCESSED_DATA_DIR, RAW_DATA_DIR
from .features import PULSE, RECORDED_FEATURES

DATASET_DIR = RAW_DATA_DIR / "saudi-attrition"
DATASET_FILE = "Original Dataset of Employee Attrition.xlsx"
CLEANED_PATH = PROCESSED_DATA_DIR / "attrition-survey-cleaned.csv"

TARGET = "left"
SOURCE = "saudi-survey"

# The workbook's headers, by their letters and digits only (its headers carry stray
# spaces, non-breaking spaces and an underscore inside "Get_ Deserved_Promotion").
COLUMNS = {
    "id": "id",
    "attrition": "attrition",
    "gender": "gender",
    "age": "age",
    "maritalstatus": "marital_status",
    "academicdegree": "academic_degree",
    "yearsexperience": "experience_answer",
    "yearsexperiencelastorganization": "tenure_answer",
    "sector": "sector",
    "department": "department",
    "jobtitle": "job_title",
    "monthlysalary": "salary_answer",
    "allowances": "allowances",
    "medicalinsurance": "medical_insurance",
    "bonus": "bonus",
    "overtime": "overtime",
    "paymentovertime": "overtime_pay",
    "rewardswagessatisfaction": "pay_satisfaction_answer",
    "getdeservedpromotion": "deserved_promotion_answer",
    "trainingprogramsduringlastthreeyears": "trainings_answer",
    "usefultrainingprograms": "training_useful_answer",
    "businesstravel": "business_travel",
    "jobsupport": "job_support_answer",
    "recognition": "recognition_answer",
    "emotionalcommitment": "commitment_answer",
    "jobengagement": "involvement_answer",
    "distancetowork": "distance_to_work",
    "worklivebalance": "work_life_balance_answer",
    "physicalstress": "physical_stress_answer",
    "psychologicalexhaustion": "exhaustion_answer",
    "jobstability": "job_security_answer",
    "healthissues": "health_issues",
    "environmentsatisfaction": "environment_satisfaction_answer",
    "jobsatisfaction": "job_satisfaction_answer",
    "jobopportunities": "job_opportunities_answer",
}

OUTCOMES = {"Yes": 1, "No": 0}

# --------------------------------------------------------------------------------------
# Answer vocabularies -> representative values in the ERP's own units
# --------------------------------------------------------------------------------------

# Q7, years with the organisation. A band's middle, in whole years completed.
TENURE_YEARS = {
    "Less than 5 years": 2.5,
    "From 5 to 10 years": 7.5,
    "From 11 to 15 years": 13.0,
    "From 16 to 20 years": 18.0,
    "From 21 to 25 years": 23.0,
    "From 26 to 30 years": 28.0,
    "From 31 to 35 years": 33.0,
    "From 36 to 40 years": 38.0,
}

# Q19, training programmes the organisation provided in the last three years.
TRAININGS = {
    "I did not receive any training": 0.0,
    "From 1 to 3 training programs": 2.0,
    "From 4 to 6 training programs": 5.0,
    "From 7 training programs to more": 8.0,
}

# The workbook's spelling of a quarterly question's answers, where it differs from the
# survey's (``features.PULSE``).
SPELLING = {"Sometime": "Sometimes"}

# The perceptions the survey asked that the model does not read (notebook §5), coded
# like the quarterly questions: least to most of the thing asked.
CANDIDATES: dict[str, tuple[str, list[str]]] = {
    "recognition": ("recognition_answer", ["No", "Yes"]),
    "job_satisfaction": ("job_satisfaction_answer", ["Not satisfied", "Satisfied", "Very satisfied"]),
    # Q25: how easy it was to get involved — in decisions, in giving opinions.
    "involvement": ("involvement_answer", ["Difficult", "Medium", "Easy"]),
    "job_support": ("job_support_answer", ["Low", "Medium", "High"]),
    "pay_satisfaction": ("pay_satisfaction_answer", ["No", "Yes"]),
    "job_opportunities": ("job_opportunities_answer", ["No", "Yes"]),
}

# Sectors with fewer respondents than this are pooled as "other" for the cross-sector
# check: a sector of a dozen people cannot carry a held-out ROC-AUC.
MIN_SECTOR = 60
OTHER_SECTOR = "other"


@dataclass
class CleaningReport:
    """What happened to every raw row, so the notebook can log and assert on it."""

    raw_rows: dict[str, int] = field(default_factory=dict)
    dropped: dict[str, int] = field(default_factory=dict)
    kept: int = 0
    positives: int = 0

    def drop(self, reason: str, count: int) -> None:
        if count:
            self.dropped[reason] = self.dropped.get(reason, 0) + int(count)

    def lines(self) -> list[str]:
        out = [f"raw rows · {', '.join(f'{k}={v}' for k, v in self.raw_rows.items())}"]
        out += [f"dropped · {reason}: {n}" for reason, n in self.dropped.items()]
        out.append(f"kept · {self.kept} rows ({self.positives} left, {self.kept - self.positives} stayed)")
        return out


# --------------------------------------------------------------------------------------
# Loading & cleaning
# --------------------------------------------------------------------------------------


def text(value) -> str:
    """An answer as plain text: invisible marks the export carries (right-to-left marks,
    a byte-order mark, the replacement character after "S.R") removed, and every run of
    whitespace — non-breaking included — one space."""
    if value is None or (isinstance(value, float) and np.isnan(value)):
        return ""
    cleaned = "".join(ch for ch in str(value) if unicodedata.category(ch) not in ("Cf", "Co", "Cn") and ch != "�")
    return re.sub(r"\s+", " ", cleaned.replace("\xa0", " ")).strip()


def load_raw(directory: Path = DATASET_DIR, filename: str = DATASET_FILE) -> pd.DataFrame:
    """Read the original workbook: every column renamed (``COLUMNS``), every answer as
    plain text (:func:`text`)."""
    raw = pd.read_excel(directory / filename, dtype=object)
    mapping = {}
    for column in raw.columns:
        key = re.sub(r"[^a-z0-9]", "", str(column).lower())
        if key not in COLUMNS:
            raise ValueError(f"{filename}: unexpected column {column!r}")
        mapping[column] = COLUMNS[key]
    missing = set(COLUMNS.values()) - set(mapping.values())
    if missing:
        raise ValueError(f"{filename}: missing columns {sorted(missing)}")
    df = raw.rename(columns=mapping)
    for column in df.columns:
        df[column] = df[column].map(text)
    return df


def clean(raw: pd.DataFrame) -> tuple[pd.DataFrame, CleaningReport]:
    """Apply every inclusion rule and return ``(tidy dataset, report)``."""
    report = CleaningReport(raw_rows={SOURCE: len(raw)})
    df = raw

    no_outcome = ~df["attrition"].isin(OUTCOMES)
    report.drop("no outcome recorded", no_outcome.sum())
    df = df[~no_outcome].copy()

    answers = [c for c in df.columns if c != "id"]
    df["pattern"] = _answer_pattern(df, answers)
    repeated = df.duplicated(subset=answers, keep="first")
    report.drop("the same response twice (all 34 answers identical)", repeated.sum())
    df = df[~repeated]

    audit = pd.DataFrame(index=df.index)
    audit["source"] = SOURCE
    audit["reference"] = df["id"].map(lambda v: f"SA-{v}")
    audit["pattern"] = df["pattern"]
    audit["sector"] = df["sector"].str.lower()
    audit["sector_group"] = merge_small_groups(audit["sector"])
    audit["department"] = df["department"].str.lower()
    target = df["attrition"].map(OUTCOMES).rename(TARGET).astype(int)
    tidy = pd.concat([audit, encode(df), candidates(df), target], axis=1).reset_index(drop=True)

    report.kept = len(tidy)
    report.positives = int(tidy[TARGET].sum())
    return tidy, report


def _vocabulary(df: pd.DataFrame, column: str, vocabulary) -> pd.Series:
    """Map one answer column through its vocabulary; an answer outside it stops the load."""
    answers = df[column].replace(SPELLING)
    unknown = sorted(set(answers) - set(vocabulary))
    if unknown:
        raise ValueError(f"unrecognised answers in {column}: {unknown}")
    lookup = vocabulary if isinstance(vocabulary, dict) else {answer: i for i, answer in enumerate(vocabulary)}
    return answers.map(lookup).astype(float)


def encode(df: pd.DataFrame) -> pd.DataFrame:
    """Turn the answers the model reads into its features, in the ERP's units and codes."""
    out = pd.DataFrame(index=df.index)
    out["tenure_years"] = _vocabulary(df, "tenure_answer", TENURE_YEARS)
    out["trainings_3y"] = _vocabulary(df, "trainings_answer", TRAININGS)
    for key, spec in PULSE.items():
        out[key] = _vocabulary(df, f"{key}_answer", spec["answers"])
    return out[RECORDED_FEATURES]


def candidates(df: pd.DataFrame) -> pd.DataFrame:
    """The perceptions the model does not read, coded the same way (``CANDIDATES``)."""
    return pd.DataFrame({key: _vocabulary(df, column, answers) for key, (column, answers) in CANDIDATES.items()},
                        index=df.index)


def merge_small_groups(groups: pd.Series, minimum: int = MIN_SECTOR) -> pd.Series:
    """Fold every group with fewer than ``minimum`` people into "other"."""
    counts = groups.value_counts()
    return groups.where(groups.map(counts) >= minimum, OTHER_SECTOR)


def load(directory: Path = DATASET_DIR) -> tuple[pd.DataFrame, CleaningReport]:
    """Load and clean the survey."""
    return clean(load_raw(directory))


def write_cleaned(tidy: pd.DataFrame, path: Path = CLEANED_PATH) -> Path:
    """Write the cleaned dataset (``data/processed/``)."""
    path.parent.mkdir(parents=True, exist_ok=True)
    tidy.to_csv(path, index=False, encoding="utf-8")
    return path


def _answer_pattern(df: pd.DataFrame, columns: list[str]) -> pd.Series:
    """A short, stable id per answer set."""
    return df[columns].astype(str).agg("|".join, axis=1).map(lambda s: hashlib.sha1(s.encode("utf-8")).hexdigest()[:10])


if __name__ == "__main__":
    import sys

    sys.stdout.reconfigure(encoding="utf-8")
    dataset, cleaning = load()
    print("\n".join(cleaning.lines()))
    print(f"wrote {write_cleaned(dataset)} ({len(dataset)} rows)")
