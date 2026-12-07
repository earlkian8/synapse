"""The attrition model and the candidates it was chosen against.

Every candidate shares :func:`.features.preprocessor`, so the comparison is between
estimators, not preprocessing, and every one is fitted through :func:`fit`, so each
weighs the two outcomes the same way. The pipeline's step names (``prep``, ``clf``) are
part of the serving contract — the inference service reads ``prep`` to align inputs.
"""

from __future__ import annotations

from sklearn.calibration import CalibratedClassifierCV
from sklearn.dummy import DummyClassifier
from sklearn.ensemble import ExtraTreesClassifier, HistGradientBoostingClassifier, RandomForestClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.pipeline import Pipeline
from sklearn.svm import SVC
from sklearn.utils.class_weight import compute_sample_weight

from .features import constraints, preprocessor

SEED = 42
CHOSEN = "Random Forest, monotone"

# The forest's settings (notebook §4; nested CV re-chooses them inside every fold, §7).
LEAF = 5
MAX_FEATURES = "sqrt"
TREES = 300


def pipeline(estimator, scale: bool = False, numeric: list[str] | None = None, indicators=True,
             extra: list[str] | None = None, signals: list[str] | None = None) -> Pipeline:
    """Shared preprocessing followed by ``estimator``. ``numeric``, ``indicators`` and
    ``extra`` change what is read, for the notebook's ablations (§5); ``signals`` names
    the signals an organisation's own model reads (``synapse_ml.local``)."""
    return Pipeline([
        ("prep", preprocessor(scale=scale, numeric=numeric, indicators=indicators, extra=extra, signals=signals)),
        ("clf", estimator),
    ])


def fit(model: Pipeline, X, y) -> Pipeline:
    """Fit with both outcomes weighted equally.

    Leavers are a minority in any real workforce, and the survey's share (43%) is not
    any company's, so unweighted every score would carry the survey's rate. Equal
    weights keep the score on the scale the tiers are cut on — 50 is "as much like the
    people who left as like those who stayed", whatever the share who left.
    """
    return model.fit(X, y, clf__sample_weight=compute_sample_weight("balanced", y))


def forest(leaf: int = LEAF, max_features: float | str = MAX_FEATURES, numeric: list[str] | None = None,
           indicators=True, extra: list[str] | None = None, signals: list[str] | None = None,
           seed: int = SEED, monotone: bool = True) -> Pipeline:
    """The served model: a Random Forest on the banded inputs, each held to its direction.

    With 1,190 rows and ten inputs that are each a handful of bands, a forest finds the
    combinations that matter (strain with insecurity, short tenure with no training)
    without assuming each answer adds on its own, and it does not need its inputs
    scaled. Every input is held to its ``features.DIRECTION`` (``monotone``): a less
    favourable answer never lowers a score, so no reason or scenario can point against
    the evidence — at a cost in ROC-AUC the notebook states (§4). Signals an
    organisation's own model reads are left free. Leaves of at least ``LEAF`` people keep
    each vote resting on several respondents. Its score is the share of trees voting
    "left" — not calibrated to any workforce's rate, which the survey's is not (§9).
    Deterministic: the seed is fixed and trees are grown one after another.
    """
    prep = preprocessor(numeric=numeric, indicators=indicators, extra=extra, signals=signals)
    return Pipeline([
        ("prep", prep),
        ("clf", RandomForestClassifier(n_estimators=TREES, min_samples_leaf=leaf, max_features=max_features,
                                       random_state=seed, n_jobs=1,
                                       monotonic_cst=constraints(prep) if monotone else None)),
    ])


def candidates(seed: int = SEED) -> dict[str, Pipeline]:
    """Every model compared in the notebook, the prior-only baseline first.
    Single-process because many small fits are faster without worker start-up."""
    return {
        "Baseline (prior)": pipeline(DummyClassifier(strategy="prior")),
        "Logistic Regression": pipeline(LogisticRegression(C=0.5, max_iter=2000), scale=True),
        "SVM (RBF), calibrated": pipeline(
            CalibratedClassifierCV(SVC(C=1.0, gamma="scale"), method="isotonic", ensemble=True, cv=5), scale=True
        ),
        "Extra Trees": pipeline(
            ExtraTreesClassifier(n_estimators=TREES, min_samples_leaf=LEAF, random_state=seed, n_jobs=1)
        ),
        "Gradient Boosting": pipeline(
            HistGradientBoostingClassifier(max_depth=3, learning_rate=0.05, max_iter=150, random_state=seed)
        ),
        "Random Forest, unconstrained": forest(seed=seed, monotone=False),
        CHOSEN: forest(seed=seed),
    }
