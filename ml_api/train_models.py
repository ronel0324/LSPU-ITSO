"""
train_models.py

Trains the XGBoost readiness model.

Inputs (same order as ml_api_app.compute_readiness_score):
    [similarity, completeness_ratio]

similarity = the SAME number shown to the user as `similarity_score`
             (effective_similarity, 0.0 - 1.0)
completeness_ratio = 0.0 / 0.5 / 1.0 from feature_utils.compute_completeness_ratio

Rules the model must follow:
    - lower similarity  -> higher readiness
    - higher completeness (project_file + application_form) -> higher readiness

Why synthetic data instead of the DB records?
    The old script used max sentence similarity between the records in the
    DB as the feature, and most of those pairs are 0.4 - 0.8 even for
    unrelated documents. The model never saw low values properly, and the
    scale was different from what the API feeds it. Since the readiness
    rule is already defined in feature_utils.generate_readiness_score(),
    we sample the whole input space evenly and let XGBoost learn it,
    with monotonic constraints so the output can NEVER go up when
    similarity goes up.
"""
import os
import numpy as np
import xgboost as xgb
from sklearn.model_selection import train_test_split
from sklearn.metrics import mean_absolute_error, mean_squared_error

import feature_utils

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
XGB_MODEL_PATH = os.path.join(BASE_DIR, "models", "xgb_readiness.json")
RANDOM_STATE = 42

COMPLETENESS_LEVELS = [0.0, 0.5, 1.0]
N_SIMILARITY_SAMPLES = 4000


def build_dataset():
    rng = np.random.default_rng(RANDOM_STATE)

    # Even coverage of 0..1, plus extra density at the low end (where most
    # real submissions land) and the exact edge values 0.0 and 1.0.
    uniform = rng.uniform(0.0, 1.0, N_SIMILARITY_SAMPLES)
    low_end = rng.uniform(0.0, 0.25, N_SIMILARITY_SAMPLES // 2)
    edges = np.array([0.0, 0.0, 0.0, 1.0, 1.0])
    # exact grid so every band boundary of the formula is covered
    grid = np.linspace(0.0, 1.0, 201)

    similarities = np.concatenate([uniform, low_end, edges, grid])

    X, y = [], []
    for sim in similarities:
        for comp in COMPLETENESS_LEVELS:
            X.append([sim, comp])
            y.append(feature_utils.generate_readiness_score(float(sim), comp))

    return np.array(X, dtype=np.float32), np.array(y, dtype=np.float32)


def sanity_check(model):
    """Print a table and fail loudly if the rules are violated."""
    print("\nSanity check (predicted readiness):")
    print(f"{'similarity':>10} | {'comp=0.0':>8} | {'comp=0.5':>8} | {'comp=1.0':>8}")
    sims = [0.0, 0.05, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.9, 1.0]
    grid = np.array([[s, c] for s in sims for c in COMPLETENESS_LEVELS], dtype=np.float32)
    pred = np.clip(model.predict(grid), 0.0, 1.0).reshape(len(sims), len(COMPLETENESS_LEVELS))
    for s, row in zip(sims, pred):
        print(f"{s:>10.2f} | {row[0]:>8.2%} | {row[1]:>8.2%} | {row[2]:>8.2%}")

    # Rule 1: similarity up -> readiness must not go up
    dense = np.linspace(0.0, 1.0, 501)
    for c in COMPLETENESS_LEVELS:
        p = model.predict(np.array([[s, c] for s in dense], dtype=np.float32))
        assert np.all(np.diff(p) <= 1e-6), f"Readiness increased with similarity (completeness={c})"

    # Rule 2: completeness up -> readiness must not go down
    for s in dense:
        p = model.predict(np.array([[s, c] for c in COMPLETENESS_LEVELS], dtype=np.float32))
        assert np.all(np.diff(p) >= -1e-6), f"Readiness decreased with completeness (similarity={s:.3f})"

    print("\nMonotonic rules OK (similarity down -> readiness up, completeness up -> readiness up)")


def main():
    X, y = build_dataset()
    print(f"Training samples: {len(X)}")

    X_train, X_test, y_train, y_test = train_test_split(
        X, y, test_size=0.2, random_state=RANDOM_STATE
    )

    model = xgb.XGBRegressor(
        n_estimators=400,
        max_depth=4,
        learning_rate=0.08,
        subsample=0.9,
        colsample_bytree=1.0,
        min_child_weight=1,
        reg_lambda=0.1,
        # feature order: [similarity, completeness]
        # similarity: -1 (higher similarity -> lower readiness)
        # completeness: +1 (more complete -> higher readiness)
        monotone_constraints=(-1, 1),
        random_state=RANDOM_STATE,
        objective="reg:squarederror",
    )
    model.fit(X_train, y_train, verbose=False)

    y_pred = np.clip(model.predict(X_test), 0.0, 1.0)
    mae = mean_absolute_error(y_test, y_pred)
    rmse = np.sqrt(mean_squared_error(y_test, y_pred))
    print(f"MAE: {mae:.4f}")
    print(f"RMSE: {rmse:.4f}")

    sanity_check(model)

    os.makedirs(os.path.dirname(XGB_MODEL_PATH), exist_ok=True)
    model.save_model(XGB_MODEL_PATH)
    print(f"\nSaved XGBoost to: {XGB_MODEL_PATH}")


if __name__ == "__main__":
    main()