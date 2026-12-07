"""How the attrition model is evaluated.

The survey has 1,190 rows — enough for a stable estimate, not enough for a single
train/test split to be trusted to the second decimal. Every estimate here is
**repeated, grouped, stratified k-fold** out-of-fold scoring: each row is scored by a
model that never saw it, rows sharing an answer pattern stay in the same fold (so a
duplicate cannot leak its own label), and each repeat reshuffles.

Whether the model is fit for *any* company is its own check (:func:`cross_sector`):
trained without one sector, scored on that sector — an employer of a kind it never saw.
"""

from __future__ import annotations

import numpy as np
import pandas as pd
from joblib import Parallel, delayed
from sklearn.base import clone
from sklearn.inspection import permutation_importance
from sklearn.metrics import average_precision_score, brier_score_loss, roc_auc_score
from sklearn.model_selection import StratifiedGroupKFold

from .model import SEED, fit

REPEATS = 10
FOLDS = 5
# Seeds no setting or input was ever chosen on: the confirmation every choice must pass.
# (The choices were made on the REPEATS seeds from SEED; tuned on those alone, a model
# once read 0.713 there and 0.61 in nested CV.)
UNSEEN_SEEDS = tuple(range(5000, 5030))
# Folds are fitted in parallel worker processes. Every split comes from a fixed seed, so
# the results are the same however many workers there are.
N_JOBS = -1


def _splits(X, y, groups, folds: int, seed: int):
    return StratifiedGroupKFold(n_splits=folds, shuffle=True, random_state=seed).split(X, y, groups)


def _fold(pipeline, X: pd.DataFrame, y: pd.Series, train, test) -> np.ndarray:
    """One fold: fit on ``train``, score ``test``."""
    return fit(clone(pipeline), X.iloc[train], y.iloc[train]).predict_proba(X.iloc[test])[:, 1]


def _out_of_fold(pipeline, X: pd.DataFrame, y: pd.Series, groups, seeds, folds: int) -> np.ndarray:
    """Out-of-fold probabilities, one row per seed: every fold of every seed in parallel."""
    tasks = [(i, train, test) for i, seed in enumerate(seeds) for train, test in _splits(X, y, groups, folds, seed)]
    scored = Parallel(n_jobs=N_JOBS)(delayed(_fold)(pipeline, X, y, train, test) for _, train, test in tasks)
    out = np.zeros((len(seeds), len(y)))
    for (i, _, test), values in zip(tasks, scored, strict=True):
        out[i, test] = values
    return out


def oof_predictions(pipeline, X: pd.DataFrame, y: pd.Series, groups, repeats: int = REPEATS,
                    folds: int = FOLDS, seed: int = SEED) -> np.ndarray:
    """Out-of-fold probabilities for each repeat, shape ``(repeats, len(y))``."""
    return _out_of_fold(pipeline, X, y, groups, [seed + r for r in range(repeats)], folds)


def per_seed_roc_auc(pipeline, X: pd.DataFrame, y: pd.Series, groups, seeds=UNSEEN_SEEDS,
                     folds: int = FOLDS) -> np.ndarray:
    """One out-of-fold ROC-AUC per seed: one reshuffled grouped CV each. Two pipelines
    scored on the same seeds are compared split for split (``paired``)."""
    return np.array([roc_auc_score(y, p) for p in _out_of_fold(pipeline, X, y, groups, list(seeds), folds)])


def paired(after: np.ndarray, before: np.ndarray) -> dict[str, float | int]:
    """How ``after`` compares with ``before`` on the same splits: the mean difference
    and on how many of the splits it came out ahead."""
    diff = np.asarray(after) - np.asarray(before)
    return {"mean_gain": float(diff.mean()), "ahead": int((diff > 0).sum()), "splits": int(len(diff))}


def summarise(oof: np.ndarray, y: pd.Series) -> dict[str, float]:
    """Mean ROC-AUC (and its spread across repeats), PR-AUC and Brier score."""
    aucs = [roc_auc_score(y, p) for p in oof]
    return {
        "roc_auc": float(np.mean(aucs)),
        "roc_auc_sd": float(np.std(aucs)),
        "pr_auc": float(np.mean([average_precision_score(y, p) for p in oof])),
        "brier": float(np.mean([brier_score_loss(y, p) for p in oof])),
    }


def _shuffled_auc(pipeline, X: pd.DataFrame, shuffled: pd.Series, groups, folds: int, seed: int) -> float:
    oof = np.zeros(len(shuffled))
    for train, test in _splits(X, shuffled, groups, folds, seed):
        oof[test] = _fold(pipeline, X, shuffled, train, test)
    return float(roc_auc_score(shuffled, oof))


def permutation_test(pipeline, X: pd.DataFrame, y: pd.Series, groups, observed: float,
                     n_permutations: int = 100, seed: int = SEED) -> tuple[np.ndarray, float]:
    """Is ``observed`` ROC-AUC distinguishable from chance?

    Shuffles the outcome, re-runs one repeat of the cross-validation, and returns the
    null distribution with the p-value (share of shuffles at least as good).
    """
    rng = np.random.default_rng(seed)
    shuffles = [pd.Series(rng.permutation(y.values), index=y.index) for _ in range(n_permutations)]
    null = np.array(Parallel(n_jobs=N_JOBS)(
        delayed(_shuffled_auc)(pipeline, X, shuffled, groups, FOLDS, 1000 + i) for i, shuffled in enumerate(shuffles)
    ))
    p_value = float((1 + (null >= observed).sum()) / (1 + n_permutations))
    return null, p_value


def cross_sector(pipeline, X: pd.DataFrame, y: pd.Series, sectors: pd.Series) -> dict[str, dict[str, float]]:
    """Leave one sector out: train on every other sector, score the one left out — does
    the model travel to a kind of employer it never saw? Per sector: the held-out
    ROC-AUC, how many people it held, and the share of them who left."""
    scores = {}
    for sector in sorted(sectors.unique()):
        held = (sectors == sector).values
        fitted = fit(clone(pipeline), X[~held], y[~held])
        scores[sector] = {
            "roc_auc": float(roc_auc_score(y[held], fitted.predict_proba(X[held])[:, 1])),
            "people": int(held.sum()),
            "left_rate": float(y[held].mean()),
        }
    return scores


def _fold_importance(pipeline, X: pd.DataFrame, y: pd.Series, train, test, seed: int) -> np.ndarray:
    fitted = fit(clone(pipeline), X.iloc[train], y.iloc[train])
    return permutation_importance(fitted, X.iloc[test], y.iloc[test], scoring="roc_auc",
                                  n_repeats=10, random_state=seed).importances_mean


def oof_permutation_importance(pipeline, X: pd.DataFrame, y: pd.Series, groups, repeats: int = 3,
                               folds: int = FOLDS, seed: int = SEED) -> pd.Series:
    """Mean drop in held-out ROC-AUC when each feature is shuffled."""
    tasks = [(train, test) for r in range(repeats) for train, test in _splits(X, y, groups, folds, seed + r)]
    importances = Parallel(n_jobs=N_JOBS)(
        delayed(_fold_importance)(pipeline, X, y, train, test, seed) for train, test in tasks
    )
    return pd.Series(np.mean(importances, axis=0), index=X.columns)


def nested_cv(build, grid: list[dict], X: pd.DataFrame, y: pd.Series, groups, repeats: int = 5,
              inner_repeats: int = 2, folds: int = FOLDS, seed: int = SEED) -> tuple[list[float], list[dict]]:
    """Does tuning flatter the estimate? Out-of-fold ROC-AUC per repeat when the
    settings are chosen inside each training fold, never seeing the rows they are
    scored on. ``build(**settings)`` makes a pipeline; ``grid`` lists the settings tried.
    Returns the per-repeat scores and the settings each outer fold chose."""
    groups = np.asarray(groups)
    scores, chosen = [], []
    for r in range(repeats):
        oof = np.zeros(len(y))
        for train, test in _splits(X, y, groups, folds, seed + 100 + r):
            X_tr, y_tr, g_tr = X.iloc[train], y.iloc[train], groups[train]
            inner = [np.mean([roc_auc_score(y_tr, p) for p in
                              oof_predictions(build(**settings), X_tr, y_tr, g_tr, inner_repeats, folds, seed + 200 + r)])
                     for settings in grid]
            best = grid[int(np.argmax(inner))]
            chosen.append(best)
            oof[test] = fit(build(**best), X_tr, y_tr).predict_proba(X.iloc[test])[:, 1]
        scores.append(float(roc_auc_score(y, oof)))
    return scores, chosen
