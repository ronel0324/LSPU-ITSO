import os
import sys
import re
import random
import itertools
import json

import numpy as np
import pandas as pd
import torch
import xgboost as xgb
import logging
import matplotlib
matplotlib.use('Agg')
import matplotlib.pyplot as plt
import seaborn as sns

from pathlib import Path
from sentence_transformers import SentenceTransformer, util
from sklearn.model_selection import train_test_split
from sklearn.metrics import (
    mean_squared_error, mean_absolute_error, r2_score,
    accuracy_score, precision_score, recall_score, f1_score,
    confusion_matrix,
)

import mysql.connector
from mysql.connector import Error as MySQLError

import feature_utils

# -------------------------------------------------------
# SETUP
# -------------------------------------------------------
logging.basicConfig(level=logging.INFO, format='%(asctime)s - %(levelname)s - %(message)s')
logger = logging.getLogger(__name__)

BASE_DIR          = os.path.dirname(os.path.abspath(__file__))
XGB_MODEL_PATH    = os.path.join(BASE_DIR, "models", "xgb_readiness.json")
SCALING_PATH      = os.path.join(BASE_DIR, "models", "feature_scaling.json")
RESULTS_DIR       = os.path.join(BASE_DIR, "evaluation_results")
RANDOM_STATE      = 42   # same as train_models.py
os.makedirs(RESULTS_DIR, exist_ok=True)

# Production decision threshold -- MUST match create_application.php's
# "similarity_score >= 0.70 => flagged as potential duplicate" rule, so
# the classification evaluation below measures the ACTUAL deployed
# behavior, not an arbitrary number picked only for evaluation purposes.
DUPLICATE_THRESHOLD = 0.70

# Per-sentence "is this sentence matched" threshold -- matches the
# `threshold=0.75` default parameter of compute_document_similarity()
# in app.py. This is DIFFERENT from DUPLICATE_THRESHOLD: it decides
# whether an individual sentence counts as "matched" when computing the
# proportion score, not whether the whole document pair is a duplicate.
SENTENCE_MATCH_THRESHOLD = 0.75

device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
logger.info(f"Using device: {device}")

# -------------------------------------------------------
# DATABASE CONFIG
# -------------------------------------------------------
# Set these as environment variables before running, e.g.:
#   export DB_HOST=localhost
#   export DB_PORT=3306
#   export DB_USER=root
#   export DB_PASSWORD=yourpassword
#   export DB_NAME=itso_db
#   export DB_TABLE=documents
#
# If your PDF-derived rows live in a SEPARATE table, also set:
#   export DB_TABLE_PDF=pdf_documents
#
# Column mapping: change these if your column names differ from
# title / abstract / source / full_text.
DB_CONFIG = {
    "host":     os.environ.get("DB_HOST", "localhost"),
    "port":     int(os.environ.get("DB_PORT", "3306")),
    "user":     os.environ.get("DB_USER", "root"),
    "password": os.environ.get("DB_PASSWORD", ""),
    "database": os.environ.get("DB_NAME", "ip_monitoring"),
}

DB_TABLE_MAIN = os.environ.get("DB_TABLE", "intellectual_properties")
DB_TABLE_PDF  = os.environ.get("DB_TABLE_PDF", "")   # leave blank if single table

# Column name mapping -- adjust the VALUES (right side) to match your
# actual MySQL column names. Keys must stay the same.
COLUMN_MAP = {
    "title":               os.environ.get("DB_COL_TITLE", "title"),
    "abstract":             os.environ.get("DB_COL_ABSTRACT", "abstract"),
    "full_text":            os.environ.get("DB_COL_FULLTEXT", "full_text"),
    "project_file":         os.environ.get("DB_COL_PROJECT_FILE", "project_file"),
    "endorsement_letter":   os.environ.get("DB_COL_ENDORSEMENT_LETTER", "endorsement_letter"),
    "application_form":     os.environ.get("DB_COL_APPLICATION_FORM", "application_form"),
    "authors":              os.environ.get("DB_COL_AUTHORS", "authors"),
    "applicant_name":       os.environ.get("DB_COL_APPLICANT_NAME", "applicant_name"),
    "tracking_id":          os.environ.get("DB_COL_TRACKING_ID", "tracking_id"),
}

# -------------------------------------------------------
# DATABASE LOADING FUNCTIONS
# -------------------------------------------------------
def _get_connection():
    try:
        conn = mysql.connector.connect(**DB_CONFIG)
        return conn
    except MySQLError as e:
        logger.error(f"Could not connect to MySQL/MariaDB: {e}")
        logger.error(
            "Check DB_HOST, DB_PORT, DB_USER, DB_PASSWORD, DB_NAME "
            "environment variables."
        )
        sys.exit(1)


def _fetch_table_as_df(conn, table_name, source_label):
    """Fetch a table and normalize it into title/abstract/source/full_text."""
    title_col              = COLUMN_MAP["title"]
    abstract_col            = COLUMN_MAP["abstract"]
    fulltext_col            = COLUMN_MAP["full_text"]
    project_file_col        = COLUMN_MAP["project_file"]
    endorsement_letter_col  = COLUMN_MAP["endorsement_letter"]
    application_form_col    = COLUMN_MAP["application_form"]
    authors_col              = COLUMN_MAP["authors"]
    applicant_name_col      = COLUMN_MAP["applicant_name"]
    tracking_id_col          = COLUMN_MAP["tracking_id"]

    cursor = conn.cursor()
    cursor.execute(f"SHOW COLUMNS FROM `{table_name}`")
    existing_cols = {row[0] for row in cursor.fetchall()}
    cursor.close()

    select_cols = []
    for logical_name, col_name in [("title", title_col),
                                    ("abstract", abstract_col),
                                    ("full_text", fulltext_col),
                                    ("project_file", project_file_col),
                                    ("endorsement_letter", endorsement_letter_col),
                                    ("application_form", application_form_col),
                                    ("authors", authors_col),
                                    ("applicant_name", applicant_name_col),
                                    ("tracking_id", tracking_id_col)]:
        if col_name in existing_cols:
            select_cols.append(col_name)
        else:
            logger.warning(
                f"Column '{col_name}' (for '{logical_name}') not found "
                f"in table '{table_name}'. Available columns: {sorted(existing_cols)}"
            )

    if not select_cols:
        raise ValueError(
            f"None of the expected columns were found in '{table_name}'. "
            f"Please set DB_COL_TITLE / DB_COL_ABSTRACT / DB_COL_FULLTEXT "
            f"env vars to match your actual schema. "
            f"Available columns: {sorted(existing_cols)}"
        )

    query = f"SELECT {', '.join(f'`{c}`' for c in select_cols)} FROM `{table_name}`"
    logger.info(f"Running: {query}")
    df = pd.read_sql(query, conn)

    rename_map = {}
    for logical_name, col_name in [("title", title_col), ("abstract", abstract_col),
                                    ("full_text", fulltext_col), ("project_file", project_file_col),
                                    ("endorsement_letter", endorsement_letter_col),
                                    ("application_form", application_form_col),
                                    ("authors", authors_col), ("applicant_name", applicant_name_col),
                                    ("tracking_id", tracking_id_col)]:
        if col_name in df.columns:
            rename_map[col_name] = logical_name
    df = df.rename(columns=rename_map)

    for col in ["title", "abstract", "full_text", "project_file", "endorsement_letter",
                "application_form", "authors", "applicant_name", "tracking_id"]:
        if col not in df.columns:
            df[col] = ""

    df["source"] = source_label

    df["full_text"] = df["full_text"].fillna("").astype(str)
    fallback_mask = df["full_text"].str.strip().eq("")
    fallback_text = (
        df["title"].fillna("").astype(str) + ". " +
        df["abstract"].fillna("").astype(str)
    ).str.strip()
    df.loc[fallback_mask, "full_text"] = fallback_text[fallback_mask]

    return df[["title", "abstract", "source", "full_text", "project_file",
               "endorsement_letter", "application_form", "authors",
               "applicant_name", "tracking_id"]]


def load_from_database():
    """
    Pulls all rows that used to come from dataset.csv and pdf_compil/
    directly from your live MySQL/MariaDB database instead.
    """
    logger.info(
        f"Connecting to MySQL/MariaDB at {DB_CONFIG['host']}:{DB_CONFIG['port']} "
        f"(db={DB_CONFIG['database']})..."
    )
    conn = _get_connection()

    try:
        frames = []

        main_df = _fetch_table_as_df(conn, DB_TABLE_MAIN, source_label="db_main")
        frames.append(main_df)
        logger.info(f"Loaded {len(main_df)} rows from table '{DB_TABLE_MAIN}'")

        if DB_TABLE_PDF:
            pdf_df = _fetch_table_as_df(conn, DB_TABLE_PDF, source_label="db_pdf")
            frames.append(pdf_df)
            logger.info(f"Loaded {len(pdf_df)} rows from table '{DB_TABLE_PDF}'")

        combined = pd.concat(frames, ignore_index=True)
    finally:
        conn.close()

    combined = combined.dropna(subset=["full_text"]).reset_index(drop=True)
    combined = combined[combined["full_text"].astype(str).str.len() > 20].reset_index(drop=True)
    return combined


def merge_sources():
    """Same role as train_models.py's merge_sources(), now backed by the live DB."""
    return load_from_database()


# -------------------------------------------------------
# TRAINING PIPELINE FUNCTIONS — same as train_models.py
# -------------------------------------------------------
def precompute_sentence_embeddings(sbert, texts):
    """Encode all documents once — same as train_models.py."""
    sentence_embeddings = {}
    for idx, text in enumerate(texts):
        sentences = feature_utils.split_sentences(text)
        if not sentences:
            sentences = [text]
        sentence_embeddings[idx] = sbert.encode(
            sentences, convert_to_tensor=True, show_progress_bar=False
        )
    return sentence_embeddings


def pair_similarity(sentence_embeddings, i, j):
    """Max sentence-level cosine similarity — same as train_models.py."""
    scores = util.cos_sim(sentence_embeddings[i], sentence_embeddings[j])
    return float(torch.max(scores))


def compute_effective_similarity(submitted_emb, reference_emb,
                                  sentence_match_threshold=SENTENCE_MATCH_THRESHOLD):
    """
    Reproduces app.py's ACTUAL production decision score exactly:
      1. compute_document_similarity() -- for each submitted sentence,
         find its best match against the reference document's
         sentences. proportion = (# submitted sentences whose best
         match >= sentence_match_threshold) / (total submitted
         sentences). max_sentence = the single highest sentence-pair
         score found anywhere.
      2. get_effective_similarity() -- if max_sentence >= 0.90, blend
         proportion and max_sentence (0.4 / 0.6 weights, capped at
         1.0); otherwise the proportion score is used as-is.

    This is the SAME value the PHP frontend compares against 0.70 to
    flag a submission as a potential duplicate -- NOT a raw max cosine
    similarity.
    """
    scores = util.cos_sim(submitted_emb, reference_emb)
    total_submitted = scores.shape[0]
    if total_submitted == 0:
        return 0.0, 0.0, 0.0

    matched = 0
    max_sentence = 0.0
    for i in range(total_submitted):
        best = float(torch.max(scores[i]))
        if best > max_sentence:
            max_sentence = best
        if best >= sentence_match_threshold:
            matched += 1

    proportion = matched / total_submitted

    if max_sentence >= 0.90:
        effective = min(1.0, (proportion * 0.4) + (max_sentence * 0.6))
    else:
        effective = proportion

    return effective, proportion, max_sentence


def is_file_present(value) -> bool:
    """
    Same presence rule as train_models.py's is_file_present() -- kept
    identical here so completeness_ratio is computed the same way in
    both training and evaluation.
    """
    if value is None:
        return False
    text = str(value).strip().lower()
    return text not in ("", "nan", "none")


def get_real_application_ids(df):
    mask = (
        df["applicant_name"].astype(str).str.strip().ne("") &
        df["tracking_id"].astype(str).str.strip().ne("")
    )
    return set(df[mask].index)


def build_records(df, sentence_embeddings, indices):
    X, y = [], []
    for i in indices:
        sims = [pair_similarity(sentence_embeddings, i, j) for j in indices if j != i]
        max_sim = max(sims) if sims else 0.0

        row = df.loc[i]
        completeness = feature_utils.compute_completeness_ratio(
            is_file_present(row.get("project_file")),
            is_file_present(row.get("application_form")),
        )

        X.append([max_sim, completeness])
        y.append(feature_utils.generate_readiness_score(max_sim, completeness))
    return np.array(X), np.array(y)


# -------------------------------------------------------
# 1. EVALUATE PatentSBERTa — Semantic Similarity Encoder
#    (Descriptive / distributional metrics -- no ground truth needed)
# -------------------------------------------------------
def evaluate_sbert(df, sentence_embeddings):
    logger.info("\n" + "="*60)
    logger.info("EVALUATING PatentSBERTa -- SEMANTIC SIMILARITY ENCODER")
    logger.info("="*60)

    texts       = df["full_text"].astype(str).tolist()
    n_docs      = len(texts)
    indices     = df.index.tolist()

    all_scores = []
    for i, j in itertools.combinations(indices, 2):
        sim = pair_similarity(sentence_embeddings, i, j)
        all_scores.append(sim)
    all_scores = np.array(all_scores)

    avg_similarity = float(np.mean(all_scores))
    median_sim     = float(np.median(all_scores))
    max_similarity = float(np.max(all_scores))
    min_similarity = float(np.min(all_scores))
    std_similarity = float(np.std(all_scores))

    high_sim   = float(np.mean(all_scores >= 0.75)) * 100
    medium_sim = float(np.mean((all_scores >= 0.50) & (all_scores < 0.75))) * 100
    low_sim    = float(np.mean(all_scores < 0.50)) * 100

    print("\n" + "="*60)
    print("  PatentSBERTa -- SEMANTIC SIMILARITY EVALUATION")
    print("="*60)
    print(f"  Model          : AI-Growth-Lab/PatentSBERTa")
    print(f"  Role           : Semantic Similarity Encoder")
    print(f"  Method         : Sentence-level max cosine similarity")
    print(f"  Samples        : {n_docs} documents (source: live MySQL DB)")
    print(f"  Pairs Compared : {len(all_scores):,}")
    print("="*60)
    print(f"  Average Cosine Similarity : {avg_similarity:.4f}")
    print(f"  Median  Cosine Similarity : {median_sim:.4f}")
    print(f"  Maximum Similarity        : {max_similarity:.4f}")
    print(f"  Minimum Similarity        : {min_similarity:.4f}")
    print(f"  Std Deviation             : {std_similarity:.4f}")
    print("  ---")
    print(f"  Distribution of Scores:")
    print(f"    High   (>=0.75) -- potential duplicates : {high_sim:.1f}% of pairs")
    print(f"    Medium (0.50-0.74) -- related work      : {medium_sim:.1f}% of pairs")
    print(f"    Low    (<0.50)   -- unique documents    : {low_sim:.1f}% of pairs")
    print("="*60)

    # ---- Plot 1: Similarity Distribution ----
    plt.figure(figsize=(9, 5))
    plt.hist(all_scores, bins=40, color='steelblue', edgecolor='white', alpha=0.85)
    plt.axvline(avg_similarity, color='red',    linestyle='--', lw=1.5, label=f'Mean = {avg_similarity:.3f}')
    plt.axvline(0.75,           color='orange', linestyle=':',  lw=1.5, label='High Sim Threshold (0.75)')
    plt.axvline(0.50,           color='green',  linestyle=':',  lw=1.5, label='Medium Sim Threshold (0.50)')
    plt.xlabel('Max Sentence-Level Cosine Similarity')
    plt.ylabel('Number of Document Pairs')
    plt.title('PatentSBERTa -- Distribution of Cosine Similarity Scores')
    plt.legend()
    plt.tight_layout()
    dist_path = os.path.join(RESULTS_DIR, "sbert_similarity_distribution.png")
    plt.savefig(dist_path, dpi=150)
    plt.close()
    logger.info(f"Distribution plot saved: {dist_path}")

    # ---- Plot 2: Heatmap (first 20 docs) ----
    n_heat = min(20, n_docs)
    heat_indices = indices[:n_heat]
    heat_matrix = np.eye(n_heat)
    for ii, i in enumerate(heat_indices):
        for jj, j in enumerate(heat_indices):
            if ii >= jj:
                continue
            sim = pair_similarity(sentence_embeddings, i, j)
            heat_matrix[ii][jj] = sim
            heat_matrix[jj][ii] = sim

    plt.figure(figsize=(12, 10))
    sns.heatmap(
        heat_matrix, annot=True, fmt='.2f', cmap='YlOrRd',
        xticklabels=[f"Doc{i+1}" for i in range(n_heat)],
        yticklabels=[f"Doc{i+1}" for i in range(n_heat)],
        linewidths=0.3
    )
    plt.title('PatentSBERTa -- Cosine Similarity Heatmap (First 20 Documents)')
    plt.tight_layout()
    heatmap_path = os.path.join(RESULTS_DIR, "sbert_similarity_heatmap.png")
    plt.savefig(heatmap_path, dpi=150)
    plt.close()
    logger.info(f"Heatmap saved: {heatmap_path}")

    # ---- Retrieval Examples (Top-1 per query) ----
    print("\n  RETRIEVAL EXAMPLES (Top-1 Most Similar per Query):")
    print("  " + "-"*56)
    retrieval_examples = []
    for i in indices[:min(5, n_docs)]:
        best_score = -1.0
        best_j = -1
        for j in indices:
            if i == j:
                continue
            sim = pair_similarity(sentence_embeddings, i, j)
            if sim > best_score:
                best_score = sim
                best_j = j
        query_text = texts[i][:80].replace('\n', ' ')
        match_text = texts[best_j][:80].replace('\n', ' ')
        print(f"  Query [{i+1:02d}]: {query_text}...")
        print(f"  Match [{best_j+1:02d}]: {match_text}...")
        print(f"  Score        : {best_score:.4f}")
        print("  " + "-"*56)
        retrieval_examples.append({
            "query_idx": i+1, "match_idx": best_j+1,
            "score": best_score,
            "query_text": query_text, "match_text": match_text
        })

    # ---- Save results ----
    result_path = os.path.join(RESULTS_DIR, "sbert_evaluation.txt")
    with open(result_path, "w", encoding="utf-8") as f:
        f.write("PatentSBERTa -- SEMANTIC SIMILARITY EVALUATION\n")
        f.write("="*60 + "\n")
        f.write(f"Model          : AI-Growth-Lab/PatentSBERTa\n")
        f.write(f"Role           : Semantic Similarity Encoder\n")
        f.write(f"Method         : Sentence-level max cosine similarity\n")
        f.write(f"Data Source    : Live MySQL/MariaDB ({DB_CONFIG['database']})\n")
        f.write(f"Samples        : {n_docs}\n")
        f.write(f"Pairs Compared : {len(all_scores):,}\n")
        f.write("="*60 + "\n")
        f.write(f"Average Cosine Similarity : {avg_similarity:.4f}\n")
        f.write(f"Median  Cosine Similarity : {median_sim:.4f}\n")
        f.write(f"Maximum Similarity        : {max_similarity:.4f}\n")
        f.write(f"Minimum Similarity        : {min_similarity:.4f}\n")
        f.write(f"Std Deviation             : {std_similarity:.4f}\n")
        f.write("---\n")
        f.write(f"Distribution:\n")
        f.write(f"  High   (>=0.75) : {high_sim:.1f}%\n")
        f.write(f"  Medium (0.50-0.74): {medium_sim:.1f}%\n")
        f.write(f"  Low    (<0.50)  : {low_sim:.1f}%\n")
        f.write("\nRetrieval Examples:\n")
        for ex in retrieval_examples:
            f.write(f"  Query [{ex['query_idx']:02d}]: {ex['query_text']}...\n")
            f.write(f"  Match [{ex['match_idx']:02d}]: {ex['match_text']}...\n")
            f.write(f"  Score: {ex['score']:.4f}\n")
            f.write("  " + "-"*50 + "\n")
    logger.info(f"PatentSBERTa results saved: {result_path}")

    return {
        "avg_cosine_similarity": avg_similarity,
        "median_similarity":     median_sim,
        "max_similarity":        max_similarity,
        "min_similarity":        min_similarity,
        "std_similarity":        std_similarity,
        "pct_high_sim":          high_sim,
        "pct_medium_sim":        medium_sim,
        "pct_low_sim":           low_sim,
    }


# -------------------------------------------------------
# 1b. EVALUATE PatentSBERTa — Classification Metrics
#     (Accuracy / Precision / Recall / F1 on a synthetic labeled
#      pair set, using the SAME 0.70 duplicate threshold and the SAME
#      effective_similarity decision score as production)
# -------------------------------------------------------
def _perturb_text(text, removal_ratio=0.2, seed=None):
    rng = random.Random(seed)
    sentences = feature_utils.split_sentences(text)
    if len(sentences) <= 1:
        return text

    n_remove = max(1, int(len(sentences) * removal_ratio))
    n_remove = min(n_remove, len(sentences) - 1)  # always keep >=1 sentence
    drop_indices = set(rng.sample(range(len(sentences)), n_remove))
    kept = [s for idx, s in enumerate(sentences) if idx not in drop_indices]
    rng.shuffle(kept)
    return ' '.join(kept)


def evaluate_sbert_classification(df, sbert, sentence_embeddings,
                                   threshold=DUPLICATE_THRESHOLD,
                                   n_pairs=40, random_state=RANDOM_STATE):
    """
    Builds a synthetic labeled test set of Duplicate / Not-Duplicate
    document pairs and evaluates PatentSBERTa's similarity-based
    classification using the SAME decision score AND threshold the live
    system uses: compute_effective_similarity() reproduces
    compute_document_similarity() + get_effective_similarity() from
    app.py exactly (proportion-of-matched-sentences, blended with the
    max sentence score when a near-exact match is found), and the
    result is compared against 0.70, matching create_application.php's
    duplicate-flagging rule.

    POSITIVE ("Duplicate") pairs:
        A real document from the dataset, paired with a perturbed
        (partially trimmed + reordered) version of itself. Because the
        perturbed text is derived FROM the original, the true label is
        unambiguous: Duplicate.

    NEGATIVE ("Not Duplicate") pairs:
        Two distinct, randomly sampled documents from the dataset.
        This is a standard proxy assumption used when no manually
        verified duplicate/non-duplicate annotations exist: distinct
        IP submissions are assumed to not be duplicates of each other.
        This assumption is a limitation, not a guarantee -- it should
        be reported as such in the thesis methodology/limitations
        section.

    Returns a dict with accuracy, precision, recall, f1, and the raw
    confusion matrix counts.
    """
    logger.info("\n" + "="*60)
    logger.info("EVALUATING PatentSBERTa -- CLASSIFICATION METRICS")
    logger.info("(synthetic Duplicate / Not-Duplicate pair set)")
    logger.info("="*60)

    rng = random.Random(random_state)
    texts = df["full_text"].astype(str).tolist()
    indices = df.index.tolist()
    n_docs = len(indices)

    if n_docs < 2:
        logger.error("Need at least 2 documents to build classification pairs.")
        return {}

    n_pairs = min(n_pairs, n_docs)

    y_true = []
    y_score = []
    pair_records = []  # for the saved report (query/match text + label)

    # ---- Build POSITIVE (Duplicate) pairs: doc vs. perturbed self ----
    positive_anchor_indices = rng.sample(indices, n_pairs)
    for seed_offset, i in enumerate(positive_anchor_indices):
        original_text = texts[i]
        perturbed_text = _perturb_text(
            original_text, removal_ratio=0.2,
            seed=random_state + seed_offset
        )

        perturbed_sentences = feature_utils.split_sentences(perturbed_text)
        if not perturbed_sentences:
            perturbed_sentences = [perturbed_text]
        perturbed_emb = sbert.encode(
            perturbed_sentences, convert_to_tensor=True, show_progress_bar=False
        )

        sim, proportion, max_sent = compute_effective_similarity(perturbed_emb, sentence_embeddings[i])

        y_true.append(1)  # 1 = Duplicate
        y_score.append(sim)
        pair_records.append({
            "type": "positive (self vs. perturbed-self)",
            "doc_idx": i + 1,
            "similarity": sim,
            "true_label": "Duplicate",
        })

    # ---- Build NEGATIVE (Not Duplicate) pairs: two distinct docs ----
    negative_pairs = set()
    attempts = 0
    while len(negative_pairs) < n_pairs and attempts < n_pairs * 20:
        i, j = rng.sample(indices, 2)
        pair_key = tuple(sorted((i, j)))
        negative_pairs.add(pair_key)
        attempts += 1

    for i, j in negative_pairs:
        sim_ij, _, _ = compute_effective_similarity(sentence_embeddings[i], sentence_embeddings[j])
        sim_ji, _, _ = compute_effective_similarity(sentence_embeddings[j], sentence_embeddings[i])
        sim = max(sim_ij, sim_ji)  # worst case: whichever direction looks more like a duplicate
        y_true.append(0)  # 0 = Not Duplicate
        y_score.append(sim)
        pair_records.append({
            "type": "negative (distinct documents)",
            "doc_idx": f"{i+1} vs {j+1}",
            "similarity": sim,
            "true_label": "Not Duplicate",
        })

    y_true = np.array(y_true)
    y_score = np.array(y_score)
    y_pred = (y_score >= threshold).astype(int)

    accuracy  = accuracy_score(y_true, y_pred)
    precision = precision_score(y_true, y_pred, zero_division=0)
    recall    = recall_score(y_true, y_pred, zero_division=0)
    f1        = f1_score(y_true, y_pred, zero_division=0)
    cm        = confusion_matrix(y_true, y_pred, labels=[1, 0])  # rows/cols: [Duplicate, Not Duplicate]

    tp, fn = cm[0]
    fp, tn = cm[1]

    print("\n" + "="*60)
    print("  PatentSBERTa -- CLASSIFICATION METRICS")
    print("  (synthetic Duplicate / Not-Duplicate pair set)")
    print("="*60)
    print(f"  Decision Threshold   : {threshold} (matches production create_application.php)")
    print(f"  Positive pairs (Duplicate)      : {n_pairs}")
    print(f"  Negative pairs (Not Duplicate)  : {len(negative_pairs)}")
    print(f"  Total pairs                     : {len(y_true)}")
    print("="*60)
    print(f"  Accuracy   : {accuracy:.4f}")
    print(f"  Precision  : {precision:.4f}")
    print(f"  Recall     : {recall:.4f}")
    print(f"  F1-score   : {f1:.4f}")
    print("  ---")
    print(f"  Confusion Matrix:")
    print(f"                        Predicted Duplicate   Predicted Not-Duplicate")
    print(f"  Actual Duplicate      {tp:>18}   {fn:>22}")
    print(f"  Actual Not-Duplicate  {fp:>18}   {tn:>22}")
    print("="*60)
    print("  NOTE: Negative pairs are distinct documents ASSUMED to be")
    print("  non-duplicates (proxy ground truth, no manual annotation).")
    print("  Report this assumption as a limitation in the thesis.")
    print("="*60)

    # ---- Plot: Confusion Matrix heatmap ----
    plt.figure(figsize=(6, 5))
    sns.heatmap(
        cm, annot=True, fmt='d', cmap='Blues',
        xticklabels=['Predicted\nDuplicate', 'Predicted\nNot Duplicate'],
        yticklabels=['Actual\nDuplicate', 'Actual\nNot Duplicate'],
        cbar=False,
    )
    plt.title(f'PatentSBERTa -- Confusion Matrix\n(threshold = {threshold})')
    plt.tight_layout()
    cm_path = os.path.join(RESULTS_DIR, "sbert_confusion_matrix.png")
    plt.savefig(cm_path, dpi=150)
    plt.close()
    logger.info(f"Confusion matrix plot saved: {cm_path}")

    # ---- Save results ----
    result_path = os.path.join(RESULTS_DIR, "sbert_classification_evaluation.txt")
    with open(result_path, "w", encoding="utf-8") as f:
        f.write("PatentSBERTa -- CLASSIFICATION METRICS\n")
        f.write("(synthetic Duplicate / Not-Duplicate pair set)\n")
        f.write("="*60 + "\n")
        f.write(
            "Methodology:\n"
            "  Positive (Duplicate) pairs   : real document vs. a perturbed\n"
            "                                 (partially trimmed + reordered)\n"
            "                                 version of itself.\n"
            "  Negative (Not Duplicate) pairs: two distinct, randomly sampled\n"
            "                                 documents from the corpus (proxy\n"
            "                                 assumption -- not manually verified).\n"
            f"  Decision score                : compute_effective_similarity(),\n"
            "                                 reproducing app.py's production\n"
            "                                 decision logic exactly (not a raw\n"
            "                                 max cosine similarity).\n"
            f"  Decision threshold            : {threshold} (matches the production\n"
            "                                 duplicate-flagging rule in\n"
            "                                 create_application.php).\n"
        )
        f.write("="*60 + "\n")
        f.write(f"Positive pairs : {n_pairs}\n")
        f.write(f"Negative pairs : {len(negative_pairs)}\n")
        f.write(f"Total pairs    : {len(y_true)}\n")
        f.write("="*60 + "\n")
        f.write(f"Accuracy   : {accuracy:.4f}\n")
        f.write(f"Precision  : {precision:.4f}\n")
        f.write(f"Recall     : {recall:.4f}\n")
        f.write(f"F1-score   : {f1:.4f}\n")
        f.write("---\n")
        f.write("Confusion Matrix (rows=actual, cols=predicted):\n")
        f.write(f"  True Positive (TP)  : {tp}\n")
        f.write(f"  False Negative (FN) : {fn}\n")
        f.write(f"  False Positive (FP) : {fp}\n")
        f.write(f"  True Negative (TN)  : {tn}\n")
        f.write("---\n")
        f.write(
            "LIMITATION: Negative pairs are assumed non-duplicates because no\n"
            "manually-verified ground truth exists in the live database. This\n"
            "is a standard proxy-evaluation approach for unsupervised\n"
            "similarity models, but should be reported as a limitation.\n"
        )
        f.write("\nSample Pair Records:\n")
        for rec in pair_records[:20]:
            f.write(
                f"  [{rec['type']}] doc(s)={rec['doc_idx']} "
                f"true={rec['true_label']} similarity={rec['similarity']:.4f}\n"
            )
    logger.info(f"Classification results saved: {result_path}")

    return {
        "threshold": threshold,
        "n_positive_pairs": n_pairs,
        "n_negative_pairs": len(negative_pairs),
        "accuracy": accuracy,
        "precision": precision,
        "recall": recall,
        "f1": f1,
        "tp": int(tp), "fn": int(fn), "fp": int(fp), "tn": int(tn),
    }


# -------------------------------------------------------
# 2. EVALUATE XGBoost Regressor
# -------------------------------------------------------
def evaluate_xgboost(df, sentence_embeddings):
    logger.info("\n" + "="*60)
    logger.info("EVALUATING XGBoost -- READINESS SCORE REGRESSOR")
    logger.info("="*60)

    xgb_model = xgb.XGBRegressor()
    xgb_model.load_model(XGB_MODEL_PATH)

    all_indices = df.index.tolist()
    train_idx, test_idx = train_test_split(
        all_indices, test_size=0.2, random_state=RANDOM_STATE
    )
    logger.info(f"Train docs: {len(train_idx)} | Test docs: {len(test_idx)}")

    # Informational only -- hindi na ginagamit para i-filter ang test set.
    real_application_ids = get_real_application_ids(df)
    real_in_test = len(real_application_ids.intersection(test_idx))
    logger.info(
        f"ITSO applications: {len(real_application_ids)} / {len(df)} total records "
        f"({real_in_test} sa loob ng test split)"
    )

    logger.info("Building test records (ALL live-DB records: real ITSO applications + external references)...")
    X_test, y_test = build_records(df, sentence_embeddings, test_idx)

    if len(X_test) == 0:
        logger.error("Not enough documents in the test split to evaluate.")
        return {}

    logger.info(
        f"Test records (all documents, real + external): {len(X_test)} "
        f"({real_in_test} real applications, {len(X_test) - real_in_test} external references)"
    )

    y_pred = np.clip(xgb_model.predict(X_test), 0.0, 1.0)

    mae  = mean_absolute_error(y_test, y_pred)
    mse  = mean_squared_error(y_test, y_pred)
    rmse = np.sqrt(mse)
    r2   = r2_score(y_test, y_pred)

    # NOTE: r2/fit here measures how closely the XGBoost model reproduces
    # generate_readiness_score(similarity, completeness) -- the
    # deterministic scoring RULE used to label the data -- not real-world
    # predictive accuracy against an independent ground truth. A high
    # value confirms the model has learned the defined scoring rule well,
    # which is the goal of this component (a consistent, automatable
    # stand-in for the rule), not evidence of forecasting an unseen outcome.
    fit = ("Excellent fit to defined scoring rule" if r2 >= 0.85 else
           "Good fit to defined scoring rule"      if r2 >= 0.70 else
           "Moderate fit to defined scoring rule"  if r2 >= 0.50 else
           "Low fit to defined scoring rule -- model may need more diverse data")

    print("\n" + "="*60)
    print("  XGBoost -- READINESS SCORE REGRESSOR EVALUATION")
    print("="*60)
    print(f"  Data Source          : Live MySQL/MariaDB ({DB_CONFIG['database']})")
    print(f"  Scope                : ALL records (real ITSO applications + external references)")
    print(f"  Features             : Max Similarity (PatentSBERTa) + Completeness Ratio")
    print(f"  Total Docs Used      : {len(df)}")
    print(f"  Test Docs            : {len(test_idx)}")
    print(f"  Test Records         : {len(X_test)}  (real: {real_in_test}, external: {len(X_test) - real_in_test})")
    print("="*60)
    print(f"  Mean Absolute Error (MAE) : {mae:.4f}")
    print(f"  Mean Squared Error  (MSE) : {mse:.4f}")
    print(f"  Root MSE (RMSE)           : {rmse:.4f}")
    print(f"  R2 Score                  : {r2:.4f}")
    print(f"  Interpretation            : {fit}")
    print(f"  Note                      : R2/fit reflects how closely the model")
    print(f"                              reproduces generate_readiness_score(),")
    print(f"                              not predictive accuracy on unseen outcomes.")
    print("="*60)

    print("\n  SAMPLE PREDICTIONS (first 10 test records):")
    print(f"  {'Actual':>8}  {'Predicted':>10}  {'Error':>8}")
    print("  " + "-"*32)
    for i in range(min(10, len(y_test))):
        err = abs(y_test[i] - y_pred[i])
        print(f"  {y_test[i]:>8.4f}  {y_pred[i]:>10.4f}  {err:>8.4f}")

    plt.figure(figsize=(8, 6))
    plt.scatter(y_test, y_pred, alpha=0.6, color='steelblue',
                edgecolors='k', linewidths=0.4, s=60)
    lims = [min(y_test.min(), y_pred.min()) - 0.05,
            max(y_test.max(), y_pred.max()) + 0.05]
    plt.plot(lims, lims, 'r--', lw=2, label='Perfect Prediction')
    plt.xlabel('Actual Readiness Score')
    plt.ylabel('Predicted Readiness Score')
    plt.title('XGBoost -- Actual vs Predicted Readiness Score')
    plt.legend()
    plt.tight_layout()
    avp_path = os.path.join(RESULTS_DIR, "xgb_actual_vs_predicted.png")
    plt.savefig(avp_path, dpi=150)
    plt.close()
    logger.info(f"Actual vs Predicted saved: {avp_path}")

    # Full 2-feature list, in the same order build_records() emits them.
    feature_names = [
        'Max Similarity Score',
        'Completeness Ratio',
    ]
    importances = xgb_model.feature_importances_

    plt.figure(figsize=(8, 5))
    bars = plt.barh(feature_names, importances, color='#dc3545', edgecolor='black')
    plt.xlabel('Feature Importance Score')
    plt.title('XGBoost -- Feature Importance\n(Similarity + Completeness)')
    plt.tight_layout()
    fi_path = os.path.join(RESULTS_DIR, "xgb_feature_importance.png")
    plt.savefig(fi_path, dpi=150)
    plt.close()
    logger.info(f"Feature importance saved: {fi_path}")

    result_path = os.path.join(RESULTS_DIR, "xgb_evaluation.txt")
    with open(result_path, "w", encoding="utf-8") as f:
        f.write("XGBoost -- READINESS SCORE REGRESSOR EVALUATION\n")
        f.write("="*60 + "\n")
        f.write(f"Data Source : Live MySQL/MariaDB ({DB_CONFIG['database']})\n")
        f.write(f"Scope       : ALL records (real ITSO applications + external references)\n")
        f.write(f"Features    : Max Similarity (PatentSBERTa) + Completeness Ratio\n")
        f.write(f"Total Docs : {len(df)}\n")
        f.write(f"Test Docs  : {len(test_idx)}\n")
        f.write(f"Test Records : {len(X_test)} (real: {real_in_test}, external: {len(X_test) - real_in_test})\n")
        f.write("="*60 + "\n")
        f.write(
            "Note: Test records include external WIPO/Google Patents/Espacenet\n"
            "reference documents in addition to real ITSO applications. External\n"
            "records may behave differently since they did not go through the\n"
            "ITSO submission process; interpret results with this in mind.\n"
        )
        f.write(f"Mean Absolute Error (MAE) : {mae:.4f}\n")
        f.write(f"Mean Squared Error  (MSE) : {mse:.4f}\n")
        f.write(f"Root MSE (RMSE)           : {rmse:.4f}\n")
        f.write(f"R2 Score                  : {r2:.4f}\n")
        f.write(f"Interpretation            : {fit}\n")
        f.write("Note                      : R2/fit reflects how closely the model\n")
        f.write("                            reproduces generate_readiness_score(),\n")
        f.write("                            not predictive accuracy on unseen outcomes.\n")
        f.write("\nFeature Importances:\n")
        for name, imp in zip(feature_names, importances):
            f.write(f"  {name}: {imp:.4f}\n")
    logger.info(f"XGBoost results saved: {result_path}")

    return {"mae": mae, "mse": mse, "rmse": rmse, "r2": r2}


# -------------------------------------------------------
# MAIN
# -------------------------------------------------------
if __name__ == "__main__":
    print("\n" + "="*60)
    print("  ITSO AI ENGINE -- MODEL EVALUATION")
    print("  Data Source: LIVE MySQL/MariaDB Database")
    print("="*60)

    df = merge_sources()
    if len(df) < 4:
        logger.error("Not enough data. Need at least 4 documents.")
        sys.exit(1)
    logger.info(f"Dataset loaded from database: {len(df)} documents")

    print("\nLoading PatentSBERTa model...")
    sbert = SentenceTransformer('AI-Growth-Lab/PatentSBERTa', device=str(device))

    logger.info(f"Precomputing sentence embeddings for {len(df)} documents...")
    sentence_embeddings = precompute_sentence_embeddings(
        sbert, df["full_text"].tolist()
    )

    sbert_results = evaluate_sbert(df, sentence_embeddings)
    sbert_classification_results = evaluate_sbert_classification(
        df, sbert, sentence_embeddings, n_pairs=len(df)
    )
    xgb_results = evaluate_xgboost(df, sentence_embeddings)

    print("\n" + "="*60)
    print("  FINAL EVALUATION SUMMARY")
    print("="*60)
    print(f"\n  PatentSBERTa -- Semantic Similarity Encoder (descriptive):")
    print(f"    Average Cosine Similarity : {sbert_results['avg_cosine_similarity']:.4f}")
    print(f"    Median  Cosine Similarity : {sbert_results['median_similarity']:.4f}")
    print(f"    Maximum Similarity        : {sbert_results['max_similarity']:.4f}")
    print(f"    Std Deviation             : {sbert_results['std_similarity']:.4f}")
    print(f"    High Sim Pairs (>=0.75)   : {sbert_results['pct_high_sim']:.1f}%")
    print(f"    Medium Sim (0.50-0.74)    : {sbert_results['pct_medium_sim']:.1f}%")
    print(f"    Low / Unique (<0.50)      : {sbert_results['pct_low_sim']:.1f}%")
    if sbert_classification_results:
        print(f"\n  PatentSBERTa -- Classification Metrics (threshold={sbert_classification_results['threshold']}):")
        print(f"    Accuracy   : {sbert_classification_results['accuracy']:.4f}")
        print(f"    Precision  : {sbert_classification_results['precision']:.4f}")
        print(f"    Recall     : {sbert_classification_results['recall']:.4f}")
        print(f"    F1-score   : {sbert_classification_results['f1']:.4f}")
    if xgb_results:
        print(f"\n  XGBoost -- Readiness Score Regressor:")
        print(f"    MAE  : {xgb_results['mae']:.4f}")
        print(f"    MSE  : {xgb_results['mse']:.4f}")
        print(f"    RMSE : {xgb_results['rmse']:.4f}")
        print(f"    R2   : {xgb_results['r2']:.4f}")
    print(f"\n  Output files: {RESULTS_DIR}")
    print("="*60 + "\n")