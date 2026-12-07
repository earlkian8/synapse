"""Readings of emotional states: what a person says about how their job feels, and what
their record suggests.

Each reading names a state research ties to leaving, the theory behind it, and the
inputs it is read from. There are two kinds:

**Emotional** — read from the person's own quarterly answers (``features.PULSE``), the
survey's questions asked in the ERP's check-in. The general model reads every one of
them, through the answers it is built from:

=====================  ==========================================  =====================
reading                built from                                  indicates
=====================  ==========================================  =====================
strain                 exhaustion, physical stress, work–life      burnout
                       balance
job insecurity         job security                                fear of losing the job
weak commitment        commitment                                  detachment
passed over            deserved promotion                          felt unfairness
workplace discomfort   environment satisfaction                    discomfort at work
stalled growth         training received, and whether it helped   not growing
=====================  ==========================================  =====================

**Behavioural** — read from what the ERP records, which no question in the survey
matched, so only an organisation's own model can learn them (ADR 0102): withdrawal
(absences and lateness), career stagnation (the promotion history), workload strain
(overtime), team mood (the department's check-in result), recognition gap (awards and
kudos) and rest (leave taken). Each indicates a state; none establishes it, and the
screens say so.

Each reading carries its level, a strength on one scale for every reading (0–3:
none, slight, clear, strong), the share who left at that level in the data the model
learned from (``profile`` / ``readings``) and, for a reading the score reads, the risk
points it is responsible for — the sum of its inputs' Shapley values
(:mod:`synapse_ml.explain`).
"""

from __future__ import annotations

from collections.abc import Callable, Mapping
from dataclasses import dataclass
from typing import Any

import numpy as np
import pandas as pd

from .features import band_of

_LONG_WAIT = band_of("years_since_promotion", 3)  # three years or more since a promotion
_HEAVY_OVERTIME = band_of("overtime_hours_90d", 26)  # more than 25 hours in 90 days


def _recorded(value: Any) -> bool:
    return value is not None and not (isinstance(value, float) and np.isnan(value))


def _code(record: Mapping[str, Any], feature: str) -> int | None:
    value = record.get(feature)
    return int(round(float(value))) if _recorded(value) else None


def _band(record: Mapping[str, Any], feature: str) -> int | None:
    value = record.get(feature)
    return band_of(feature, float(value)) if _recorded(value) else None


# ---- emotional: the person's own answers ------------------------------------------------


def _strain(record: Mapping[str, Any]) -> int | None:
    """Low · Moderate · High · Severe, on the three answers' strain added up (0–6):
    exhaustion and physical stress as answered (No 0, Sometimes 1, Yes 2), work–life
    balance turned round (Easy 0, Medium 1, Difficult 2). All three are needed."""
    codes = [_code(record, f) for f in ("exhaustion", "physical_stress", "work_life_balance")]
    if any(c is None for c in codes):
        return None
    total = codes[0] + codes[1] + (2 - codes[2])
    return 0 if total <= 1 else 1 if total <= 3 else 2 if total <= 5 else 3


def _insecurity(record: Mapping[str, Any]) -> int | None:
    """Secure · Insecure."""
    code = _code(record, "job_security")
    return None if code is None else 1 - code


def _commitment(record: Mapping[str, Any]) -> int | None:
    """Strong · Moderate · Weak."""
    code = _code(record, "commitment")
    return None if code is None else 2 - code


def _passed_over(record: Mapping[str, Any]) -> int | None:
    """Treated fairly · Passed over."""
    code = _code(record, "deserved_promotion")
    return None if code is None else 1 - code


def _environment(record: Mapping[str, Any]) -> int | None:
    """Satisfied · Mixed · Dissatisfied."""
    code = _code(record, "environment_satisfaction")
    return None if code is None else 2 - code


def _growth(record: Mapping[str, Any]) -> int | None:
    """Growing · Some · Stalled: training received in three years, and whether it helped.
    Growing is training that helped; stalled is none at all, with none that helped."""
    trainings, useful = _band(record, "trainings_3y"), _code(record, "training_useful")
    if trainings is None or useful is None:
        return None
    if trainings > 0 and useful == 1:
        return 0
    return 2 if trainings == 0 and useful == 0 else 1


# ---- behavioural: what the record shows ---------------------------------------------------


def _withdrawal(record: Mapping[str, Any]) -> int | None:
    """None · Low · Moderate · High, on the two attendance bands added together (0–8).
    Both inputs are needed: one count alone says nothing about the other."""
    absences, lates = _band(record, "absences_90d"), _band(record, "lates_90d")
    if absences is None or lates is None:
        return None
    total = absences + lates
    return 0 if total == 0 else 1 if total <= 2 else 2 if total <= 4 else 3


def _stagnation(record: Mapping[str, Any]) -> int | None:
    """Progressing · Not yet promoted · Plateaued · Stalled: whether there was a promotion,
    and whether the wait since it (or since joining) has reached three years."""
    wait, ever = _band(record, "years_since_promotion"), record.get("ever_promoted")
    if wait is None or not _recorded(ever):
        return None
    long_wait = wait >= _LONG_WAIT
    if float(ever) > 0:
        return 2 if long_wait else 0
    return 3 if long_wait else 1


def _workload(record: Mapping[str, Any]) -> int | None:
    """None · Normal · High · Very high, on overtime hours in the last 90 days."""
    overtime = _band(record, "overtime_hours_90d")
    if overtime is None:
        return None
    return 0 if overtime == 0 else 1 if overtime < _HEAVY_OVERTIME else 2 if overtime == _HEAVY_OVERTIME else 3


def _team_mood(record: Mapping[str, Any]) -> int | None:
    """Good · Steady · Strained · Low, on the department's mean mood (1–5)."""
    mood = record.get("team_mood")
    if not _recorded(mood):
        return None
    mood = float(mood)
    return 0 if mood >= 4.0 else 1 if mood >= 3.25 else 2 if mood >= 2.5 else 3


def _recognition_gap(record: Mapping[str, Any]) -> int | None:
    """Recent · Within a year · Over a year · Over two years, since the last award or kudos."""
    months = record.get("months_since_recognition")
    if not _recorded(months):
        return None
    months = float(months)
    return 0 if months < 6 else 1 if months < 12 else 2 if months < 24 else 3


def _rest(record: Mapping[str, Any]) -> int | None:
    """Regular · Little · None taken, on approved leave days over the last year."""
    days = record.get("leave_days_365d")
    if not _recorded(days):
        return None
    days = float(days)
    return 0 if days >= 5 else 1 if days > 0 else 2


@dataclass(frozen=True)
class Indicator:
    key: str
    label: str
    # The state the answers or the behaviour are read as.
    indicates: str
    theory: str
    inputs: tuple[str, ...]
    # Least to most of the state.
    levels: tuple[str, ...]
    level: Callable[[Mapping[str, Any]], int | None]
    # "emotional": the person's own answers; "behavioural": read from the record.
    kind: str = "emotional"
    # Why the score does not read it, when it does not (shown with the reading).
    not_read: str | None = None
    # Only an organisation's own records hold it (ADR 0102): the general model can't read it.
    own_records: bool = False

    def strength(self, level: int) -> int:
        """A level on the one scale every reading shares (0 none, 1 slight, 2 clear,
        3 strong), however many levels it has: two levels are none and strong."""
        return round(3 * level / (len(self.levels) - 1))


CATALOGUE: tuple[Indicator, ...] = (
    Indicator(
        key="strain",
        label="Strain",
        indicates="Emotional exhaustion (burnout)",
        theory="Job Demands–Resources model (Bakker & Demerouti, 2007); burnout and turnover "
        "(Maslach, Schaufeli & Leiter, 2001).",
        inputs=("exhaustion", "physical_stress", "work_life_balance"),
        levels=("Low", "Moderate", "High", "Severe"),
        level=_strain,
    ),
    Indicator(
        key="job_insecurity",
        label="Job insecurity",
        indicates="Fear of losing the job",
        theory="Job insecurity raises the intention to leave (Sverke, Hellgren & Näswall, 2002).",
        inputs=("job_security",),
        levels=("Secure", "Insecure"),
        level=_insecurity,
    ),
    Indicator(
        key="weak_commitment",
        label="Weak commitment",
        indicates="Emotional detachment from the organisation",
        theory="Affective commitment is the attitude most strongly tied to staying (Meyer, Stanley, "
        "Herscovitch & Topolnytsky, 2002).",
        inputs=("commitment",),
        levels=("Strong", "Moderate", "Weak"),
        level=_commitment,
    ),
    Indicator(
        key="passed_over",
        label="Passed over",
        indicates="Feeling unfairly treated over promotion",
        theory="Organisational justice (Colquitt, Conlon, Wesson, Porter & Ng, 2001).",
        inputs=("deserved_promotion",),
        levels=("Treated fairly", "Passed over"),
        level=_passed_over,
    ),
    Indicator(
        key="workplace_discomfort",
        label="Workplace discomfort",
        indicates="Discomfort with the people and conditions at work",
        theory="Working conditions as hygiene factors (Herzberg, Mausner & Snyderman, 1959).",
        inputs=("environment_satisfaction",),
        levels=("Satisfied", "Mixed", "Dissatisfied"),
        level=_environment,
    ),
    Indicator(
        key="stalled_growth",
        label="Stalled growth",
        indicates="Feeling they are not growing",
        theory="Perceived investment in employee development (Lee & Bruvold, 2003).",
        inputs=("trainings_3y", "training_useful"),
        levels=("Growing", "Some", "Stalled"),
        level=_growth,
    ),
    Indicator(
        key="withdrawal",
        label="Withdrawal",
        indicates="Emotional disengagement",
        theory="Withdrawal progression: lateness and absence come before quitting "
        "(Rosse, 1988; Hanisch & Hulin, 1990, 1991; Berry, Lelchook & Clark, 2012).",
        inputs=("absences_90d", "lates_90d"),
        levels=("None", "Low", "Moderate", "High"),
        level=_withdrawal,
        kind="behavioural",
        own_records=True,
    ),
    Indicator(
        key="career_stagnation",
        label="Career stagnation",
        indicates="Career frustration",
        theory="Career plateau research; Herzberg's two-factor theory (advancement as a motivator).",
        inputs=("years_since_promotion", "ever_promoted"),
        levels=("Progressing", "Not yet promoted", "Plateaued", "Stalled"),
        level=_stagnation,
        kind="behavioural",
        own_records=True,
    ),
    Indicator(
        key="workload_strain",
        label="Workload strain",
        indicates="Emotional exhaustion (burnout)",
        theory="Job Demands–Resources model (Bakker & Demerouti, 2007).",
        inputs=("overtime_hours_90d",),
        levels=("None", "Normal", "High", "Very high"),
        level=_workload,
        kind="behavioural",
        own_records=True,
    ),
    Indicator(
        key="team_mood",
        label="Team mood",
        indicates="The mood around them",
        theory="Unit-level engagement and satisfaction predict turnover (Harter, Schmidt & Hayes, 2002); "
        "collective turnover (Heavey, Holwerda & Hausknecht, 2013).",
        inputs=("team_mood", "team_engagement", "team_leave_thoughts"),
        levels=("Good", "Steady", "Strained", "Low"),
        level=_team_mood,
        kind="behavioural",
        own_records=True,
    ),
    Indicator(
        key="recognition_gap",
        label="Recognition gap",
        indicates="Feeling unrecognised",
        theory="Recognition as a motivator (Herzberg's two-factor theory); recognition predicted staying "
        "the next year (Walk, Zhang & Littlepage, 2019).",
        inputs=("months_since_recognition",),
        levels=("Recent", "Within a year", "Over a year", "Over two years"),
        level=_recognition_gap,
        kind="behavioural",
        own_records=True,
    ),
    Indicator(
        key="rest",
        label="Rest",
        indicates="Strain from too little rest",
        theory="Effort–Recovery model: strain builds when effort is not followed by recovery "
        "(Meijman & Mulder, 1998).",
        inputs=("leave_days_365d",),
        levels=("Regular", "Little", "None taken"),
        level=_rest,
        kind="behavioural",
        own_records=True,
    ),
)

# Why a reading only an organisation's own records hold is not read, by whose model.
_NOT_READ_GENERAL = ("Only your organisation's own model can learn this: the survey the general model learned "
                     "from never asked it. It is kept with every score until your model graduates.")
_NOT_READ_LOCAL = ("Your own model tried it on your records and left it out, because it did not make the "
                   "score more accurate.")

BY_KEY = {indicator.key: indicator for indicator in CATALOGUE}


def level_label(key: str, record: Mapping[str, Any]) -> str | None:
    """A reading's level for one record, in words; None when its inputs are not on record."""
    indicator = BY_KEY[key]
    level = indicator.level(record)
    return None if level is None else indicator.levels[level]


def status(indicator: Indicator, players: Mapping[str, list[str]]) -> str:
    """How a model reads an indicator: ``"direct"`` (one of its inputs), ``"inputs"``
    (through every one of the inputs it is built from) or ``"none"``."""
    # Direct: the model reads the indicator itself, as one input built from all of its
    # own (a signal may share an indicator's name, as team_mood does: that is an input).
    if list(players.get(indicator.key, [])) == list(indicator.inputs) and len(indicator.inputs) > 1:
        return "direct"
    read = {name for inputs in players.values() for name in inputs}
    return "inputs" if set(indicator.inputs) <= read else "none"


def not_read(indicator: Indicator, players: Mapping[str, list[str]], local: bool) -> str | None:
    """Why ``indicator`` is not in this model's score, or None when it is."""
    if status(indicator, players) != "none":
        return None
    if indicator.own_records:
        return _NOT_READ_LOCAL if local else _NOT_READ_GENERAL
    return indicator.not_read


def definitions(players: Mapping[str, list[str]], local: bool = False) -> list[dict[str, Any]]:
    """Every reading as a run's reference states it once: what it indicates, the theory,
    its inputs and levels, its kind, and whether this model reads it (``local``: an
    organisation's own model, whose reasons for leaving one out are its own)."""
    return [
        {
            "key": ind.key,
            "label": ind.label,
            "indicates": ind.indicates,
            "theory": ind.theory,
            "inputs": list(ind.inputs),
            "levels": list(ind.levels),
            "kind": ind.kind,
            "read": status(ind, players),
            "not_read": not_read(ind, players, local),
            "own_records": ind.own_records,
        }
        for ind in CATALOGUE
    ]


def profile(records: pd.DataFrame, y) -> dict[str, list[dict[str, Any]]]:
    """Leave rates by level, for every reading the records can place people on."""
    left = np.asarray(y, dtype=int)
    rows = records.to_dict("records")
    table: dict[str, list[dict[str, Any]]] = {}
    for ind in CATALOGUE:
        if not set(ind.inputs) <= set(records.columns):
            continue
        levels = np.array([ind.level(row) for row in rows], dtype=object)
        bands = []
        for i, name in enumerate(ind.levels):
            mask = levels == i
            people = int(mask.sum())
            if people:
                leavers = int(left[mask].sum())
                bands.append({"band": name, "people": people, "left": leavers, "rate": round(leavers / people, 4)})
        if bands:
            table[ind.key] = bands
    return table


def readings(
    record: Mapping[str, Any],
    players: Mapping[str, list[str]],
    contributions: Mapping[str, float],
    evidence: Mapping[str, Any] | None,
) -> list[dict[str, Any]]:
    """One record's readings: each level the record can be placed on, with its strength,
    the risk points the score gives it (``None`` when the model does not read it) and
    the share who left at that level in the data the model learned from."""
    table = (evidence or {}).get("indicators") or {}
    out = []
    for ind in CATALOGUE:
        level = ind.level(record)
        if level is None:
            continue
        read = status(ind, players)
        if read == "direct":
            points = contributions.get(ind.key, 0.0)
        elif read == "inputs":
            points = sum(contributions.get(name, 0.0) for name in ind.inputs)
        else:
            points = None
        band = next((row for row in table.get(ind.key, []) if row["band"] == ind.levels[level]), None)
        out.append(
            {
                "key": ind.key,
                "kind": ind.kind,
                "level": ind.levels[level],
                "rank": level,
                "strength": ind.strength(level),
                "read": read,
                "points": None if points is None else round(float(points), 1),
                "inputs": {name: _plain(record.get(name)) for name in ind.inputs if _recorded(record.get(name))},
                "evidence": None if band is None else {
                    "rate": band["rate"],
                    "people": band["people"],
                    "overall_rate": (evidence or {}).get("overall_rate"),
                },
            }
        )
    return out


def _plain(value: Any) -> Any:
    return value.item() if isinstance(value, np.generic) else value
