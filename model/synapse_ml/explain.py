"""Why a model scored a record the way it did, in the units its score is read in.

Every served model explains a score the same way: by **exact Shapley values** against a
*typical* record (the reference's medians / modes — what the pipeline's own imputers
learned, or the served model's ``typical``). Each recorded input gets the share of
the gap between the typical record's score and this record's score that it is
responsible for, averaged over every order the inputs could be revealed in (Lundberg
& Lee, 2017; with a single reference point this is "baseline Shapley", Sundararajan &
Najmi, 2020). Two properties make it the right tool for an HR screen:

- **They add up.** ``typical score + Σ contributions = this score`` exactly, so the
  page can draw the score as a walk from the typical record to this one and every
  step is the model's own arithmetic, not an approximation.
- **Only recorded facts move it.** An input the record does not carry is imputed to
  the typical value, and an input equal to the typical value contributes exactly
  zero, so nothing that was not observed is ever offered as a reason.

The general models read at most ten inputs, so the exact sum over every coalition
(2^10 = 1,024 rows per record) is affordable — one batched ``predict`` call for a whole
run. An organisation's own attrition model can read more (its signals, ADR 0102); past
``MAX_INPUTS`` the values are estimated from ``SAMPLES`` random orders of revealing the
inputs, each paired with its reverse (Castro, Gómez & Tejada, 2009). The estimate still
adds up exactly: along every order, the steps sum to this score minus the typical one.

A **player** can stand for several inputs (``groups``): when a model reads two inputs
only as one derived value — attrition's withdrawal, built from absences and lateness —
they are revealed together, so the reason is the derived value's and the two are never
split into halves of a whole that the model never reads apart.
"""

from __future__ import annotations

from collections.abc import Callable, Mapping, Sequence
from math import factorial
from typing import Any

import numpy as np

# The exact computation evaluates 2^n coalitions per record; past this many inputs the
# values are estimated from sampled orders instead.
MAX_INPUTS = 10
# Orders sampled per record past MAX_INPUTS (half of them the reverse of the other half),
# and the seed they are drawn from, so the same record is always explained the same way.
SAMPLES = 64
SEED = 42


def _weights(n: int) -> list[float]:
    """Shapley weight of a coalition of size k (excluding the input itself) among n."""
    return [factorial(k) * factorial(n - k - 1) / factorial(n) for k in range(n)]


def shapley(
    rows: Sequence[Mapping[str, Any]],
    explained: Sequence[Sequence[str]],
    typical: Mapping[str, Any],
    predict: Callable[[list[dict[str, Any]]], Sequence[float]],
    groups: Mapping[str, Sequence[str]] | None = None,
) -> list[tuple[float, dict[str, float]]]:
    """Baseline Shapley values for each row: exact up to ``MAX_INPUTS`` players, sampled
    past it.

    ``explained[i]`` names the players to attribute for ``rows[i]`` (its recorded
    ones); every other key is passed through unchanged. A player is an input, or a name
    in ``groups`` standing for the inputs it lists, which are set to their typical
    values together. ``predict`` maps a list of records to scores on the scale the
    explanation is read in. Returns, per row, the typical record's score and each
    explained player's contribution; they sum to the row's own score.
    """
    groups = groups or {}
    rng = np.random.default_rng(SEED)
    batch: list[dict[str, Any]] = []
    plans: list[tuple[int, list[list[int]] | None]] = []

    def hybrid(row: Mapping[str, Any], names: Sequence[str], revealed: set[int]) -> dict[str, Any]:
        out = dict(row)
        for j, name in enumerate(names):
            if j not in revealed:
                for field in groups.get(name, (name,)):
                    out[field] = typical[field]
        return out

    for row, names in zip(rows, explained, strict=True):
        n = len(names)
        if n <= MAX_INPUTS:
            plans.append((len(batch), None))
            batch.extend(hybrid(row, names, {j for j in range(n) if (mask >> j) & 1}) for mask in range(1 << n))
            continue
        orders = [list(rng.permutation(n)) for _ in range(SAMPLES // 2)]
        orders += [order[::-1] for order in orders]
        plans.append((len(batch), orders))
        for order in orders:
            batch.extend(hybrid(row, names, set(order[:k])) for k in range(n + 1))

    values = np.asarray(predict(batch), dtype=float) if batch else np.array([])

    out: list[tuple[float, dict[str, float]]] = []
    for names, (start, orders) in zip(explained, plans, strict=True):
        n = len(names)
        contributions: dict[str, float] = {}
        if orders is None:
            v = values[start : start + (1 << n)]
            weights = _weights(n) if n else []
            for j, name in enumerate(names):
                bit = 1 << j
                total = 0.0
                for mask in range(1 << n):
                    if mask & bit:
                        continue
                    total += weights[mask.bit_count()] * (v[mask | bit] - v[mask])
                contributions[name] = float(total)
            out.append((float(v[0]), contributions))
            continue
        steps = values[start : start + len(orders) * (n + 1)].reshape(len(orders), n + 1)
        totals = np.zeros(n)
        for order, v in zip(orders, steps, strict=True):
            for k, j in enumerate(order):
                totals[j] += v[k + 1] - v[k]
        for j, name in enumerate(names):
            contributions[name] = float(totals[j] / len(orders))
        out.append((float(steps[0][0]), contributions))
    return out
