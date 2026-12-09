"""
Train XGBoost with Synthetic Data Augmentation

Problem: All training data is from Completed (approved) applications,
         causing biased/homogeneous training set.
         
Solution: Generate synthetic examples representing:
          - High similarity (duplicates) → low readiness
          - Medium similarity (revisions needed) → medium readiness
          - Low similarity (original) → high readiness
          
This provides the diversity XGBoost needs to learn the inverse
similarity-readiness relationship.
"""

import numpy as np
import xgboost as xgb
import os
from sklearn.model_selection import train_test_split
from sklearn.metrics import mean_absolute_error, mean_squared_error
import feature_utils

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
XGB_MODEL_PATH = os.path.join(BASE_DIR, "models", "xgb_readiness.json")

def generate_synthetic_dataset(n_samples=1000):
    """
    Generate synthetic training data covering the full range of
    similarity scores and completeness ratios.
    """
    X = []
    y = []
    
    for _ in range(n_samples):
        # Generate random features
        similarity = np.random.uniform(0.3, 1.0)  # Realistic range
        completeness = np.random.choice([0.0, 0.5, 1.0])  # Discrete values
        
        # Compute target using domain formula
        readiness = feature_utils.generate_readiness_score(similarity, completeness)
        
        X.append([similarity, completeness])
        y.append(readiness)
    
    return np.array(X), np.array(y)

def main():
    print("Generating synthetic training data...")
    X, y = generate_synthetic_dataset(n_samples=1000)
    
    # Split
    X_train, X_test, y_train, y_test = train_test_split(
        X, y, test_size=0.2, random_state=42
    )
    
    print(f"Training samples: {len(X_train)}")
    print(f"Test samples: {len(X_test)}")
    print(f"Similarity range: [{X[:, 0].min():.2f}, {X[:, 0].max():.2f}]")
    print(f"Readiness range: [{y.min():.2f}, {y.max():.2f}]")
    
    # Train XGBoost
    print("\nTraining XGBoost...")
    model = xgb.XGBRegressor(
        n_estimators=200,
        max_depth=5,
        learning_rate=0.05,
        subsample=0.9,
        colsample_bytree=0.9,
        min_child_weight=1,
        gamma=0.01,
        reg_alpha=0.01,
        reg_lambda=0.1,
        random_state=42,
        objective="reg:squarederror",
    )
    model.fit(X_train, y_train, verbose=True)
    
    # Evaluate
    y_pred = np.clip(model.predict(X_test), 0.0, 1.0)
    mae = mean_absolute_error(y_test, y_pred)
    rmse = np.sqrt(mean_squared_error(y_test, y_pred))
    
    print(f"\nTest MAE: {mae:.4f}")
    print(f"Test RMSE: {rmse:.4f}")
    
    # Test predictions at key points
    print("\n=== Sample Predictions ===")
    test_cases = [
        ([0.95, 1.0], "Very High Similarity (duplicate)"),
        ([0.80, 1.0], "High Similarity (needs review)"),
        ([0.65, 1.0], "Medium Similarity (moderate)"),
        ([0.50, 1.0], "Low Similarity (original)"),
        ([0.35, 1.0], "Very Low Similarity (highly original)"),
        ([0.80, 0.5], "High Similarity + Incomplete"),
        ([0.50, 0.0], "Low Similarity + No Files"),
    ]
    
    for features, description in test_cases:
        pred = model.predict([features])[0]
        formula = feature_utils.generate_readiness_score(features[0], features[1])
        print(f"{description:40} | XGBoost: {pred:.3f} | Formula: {formula:.3f}")
    
    # Save model
    os.makedirs(os.path.dirname(XGB_MODEL_PATH), exist_ok=True)
    model.save_model(XGB_MODEL_PATH)
    print(f"\n✓ Model saved to: {XGB_MODEL_PATH}")
    print("\nNext: Restart ML API server to use the new model")

if __name__ == "__main__":
    main()
