from flask import Flask, request, jsonify
from sentence_transformers import SentenceTransformer, util
import torch
import numpy as np
import logging
import pymupdf
import re
import os
import platform
import pytesseract
from PIL import Image
import io
import json
import feature_utils
import xgboost as xgb
from concurrent.futures import ThreadPoolExecutor
from collections import OrderedDict
import time
import pickle

# ---------------------------------------------------------------
# OS-specific Tesseract path
# ---------------------------------------------------------------
if platform.system() == "Windows":
    pytesseract.pytesseract.tesseract_cmd = r'C:\Program Files\Tesseract-OCR\tesseract.exe'
# On Linux, pytesseract automatically finds it via the system PATH

# Setup logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

app = Flask(__name__)

app.config['MAX_CONTENT_LENGTH'] = 55 * 1024 * 1024
app.config['MAX_FORM_MEMORY_SIZE'] = 15 * 1024 * 1024
app.config['MAX_FORM_PARTS'] = 20000

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

print("Loading ITSO Custom AI Models...")

# Device configuration
device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
logger.info(f"Using device: {device}")

# Load Similarity Model (PatentSBERTa)
try:
    print("Loading PatentSBERTa model...")
    try:
        similarity_model = SentenceTransformer('AI-Growth-Lab/PatentSBERTa', device=str(device), local_files_only=True)
        print("Model loaded from cache (offline mode)")
    except Exception:
        print("Model not in cache, downloading from HuggingFace...")
        similarity_model = SentenceTransformer('AI-Growth-Lab/PatentSBERTa', device=str(device))
        print("Model downloaded and loaded successfully")
except Exception as e:
    print(f"ERROR: Failed to load model")
    print(f"  {e}")
    print()
    print("SOLUTION:")
    print("1. Make sure you have internet connection")
    print("2. Run: download_models.bat (one-time setup)")
    print("3. Models will be cached for offline use")
    print()
    print("After downloading once, the ML API will work offline.")
    print()
    raise RuntimeError("AI model not available. Please run download_models.bat with internet connection.") from e

# Load XGBoost readiness model (2 features: max sentence similarity + completeness)
XGB_MODEL_PATH = os.path.join(BASE_DIR, "models", "xgb_readiness.json")
SCALING_PATH = os.path.join(BASE_DIR, "models", "feature_scaling.json")

print("Loading XGBoost readiness model...")
try:
    readiness_model = xgb.XGBRegressor()
    readiness_model.load_model(XGB_MODEL_PATH)
    print("XGBoost readiness model loaded")
except Exception as e:
    print(f"ERROR: Failed to load XGBoost readiness model")
    print(f"  {e}")
    print()
    print("SOLUTION: Run train_models.py first to generate models/xgb_readiness.json")
    print()
    raise RuntimeError("XGBoost readiness model not available. Please run train_models.py.") from e

def compute_readiness_score(
    effective_similarity: float,
    project_file_present: bool,
    application_form_present: bool,
    campus_present: bool = True,
    department_present: bool = True,
) -> float:
    """
    Predicts readiness using the trained XGBoost model, whose 2 input
    features are [similarity, completeness_ratio] -- matches
    train_models.py exactly. Length-based features were removed: the
    readiness decision is meant to be purely "how similar is this, and
    are the required files present", not influenced by document length.
    """
    completeness = feature_utils.compute_completeness_ratio(
        project_file_present=project_file_present,
        application_form_present=application_form_present,
        campus_present=campus_present,
        department_present=department_present,
    )

    features = [[effective_similarity, completeness]]

    logger.info(
        f"[READINESS DEBUG] similarity={effective_similarity:.4f} "
        f"project_file_present={project_file_present} "
        f"application_form_present={application_form_present} "
        f"campus_present={campus_present} "
        f"department_present={department_present} "
        f"completeness={completeness}"
    )

    pred = readiness_model.predict(features)
    logger.info(f"[READINESS DEBUG] raw_prediction={float(pred[0]):.4f}")

    return float(np.clip(pred, 0.0, 1.0)[0])


# ---------------------------------------------------------------
# EXPLAINABILITY: why did the model give this readiness score?
# ---------------------------------------------------------------
READINESS_FEATURES = [
    ("similarity",   "Similarity to existing records"),
    ("completeness", "Document completeness"),
]  # same order as the feature list in compute_readiness_score / train_models.py


def explain_readiness(effective_similarity, project_file_present, application_form_present, campus_present=True, department_present=True):
    """
    Per-prediction breakdown of the readiness score using XGBoost's built-in
    contributions (pred_contribs, SHAP-style). Numbers are in percentage
    points: baseline + each factor's impact = the model's raw score.
    Returns None on any failure so the main response is never broken.
    """
    try:
        completeness = feature_utils.compute_completeness_ratio(
            project_file_present=project_file_present,
            application_form_present=application_form_present,
            campus_present=campus_present,
            department_present=department_present,
        )
        values = [effective_similarity, completeness]

        dmat = xgb.DMatrix(np.array([values], dtype=np.float32))
        contribs = readiness_model.get_booster().predict(
            dmat, pred_contribs=True, validate_features=False
        )[0]  # [similarity, completeness, bias]

        baseline = float(contribs[-1]) * 100
        factors = []
        raw = baseline
        for (key, label), val, c in zip(READINESS_FEATURES, values, contribs[:-1]):
            impact = float(c) * 100
            raw += impact
            factors.append({
                "feature": key,
                "label": label,
                "value": round(float(val), 4),
                "value_display": f"{float(val) * 100:.1f}%",
                "impact": round(impact, 1),
            })
        factors.sort(key=lambda f: abs(f["impact"]), reverse=True)

        pred = float(readiness_model.predict(np.array([values], dtype=np.float32))[0])
        final = float(np.clip(pred, 0.0, 1.0)) * 100
        adjustment = round(final - raw, 1)  # non-zero only if the raw output was clipped to 0-100%

        top = factors[0]
        if abs(top["impact"]) < 0.05:
            summary = "No single factor changed the score noticeably from the baseline."
        else:
            direction = "raised" if top["impact"] > 0 else "lowered"
            summary = (
                f"The biggest influence was {top['label'].lower()} "
                f"({top['value_display']}), which {direction} the score "
                f"by {abs(top['impact']):.1f} points."
            )

        logger.info(f"[READINESS EXPLAIN] baseline={baseline:.1f} factors={factors} final={final:.1f}")

        return {
            "baseline": round(baseline, 1),
            "factors": factors,
            "adjustment": adjustment,
            "final": round(final, 1),
            "summary": summary,
        }
    except Exception as e:
        logger.error(f"explain_readiness failed: {e}", exc_info=True)
        return None


def parse_bool_flag(value, default: bool) -> bool:
    """
    Accepts a bool, or a string like "true"/"false"/"1"/"0" (as form data
    always arrives as strings), and falls back to `default` if the value
    is missing or unrecognized.
    """
    if value is None:
        return default
    if isinstance(value, bool):
        return value
    text = str(value).strip().lower()
    if text in ("true", "1", "yes", "on"):
        return True
    if text in ("false", "0", "no", "off"):
        return False
    return default


# Hybrid similarity-scan configuration
FULL_SCAN_THRESHOLD = 10
COARSE_TOP_K = 10

# Low-sentence-count confidence guard
MIN_SENTENCES_FOR_FULL_CONFIDENCE = 5

# Minimum words for a submitted sentence to be scanned (drops junk lines
# such as page numbers, reference fragments, table-of-contents entries)
MIN_SENTENCE_WORDS = 8

# OCR configuration
OCR_DPI = 200
OCR_MAX_WORKERS = 4

# PDF Upload Limits
MAX_PDF_SIZE = 50 * 1024 * 1024

MAX_CACHE_SIZE = 500
_ref_embedding_cache = OrderedDict()  # Sentence-level cache
_doc_embedding_cache = OrderedDict()  # Document-level cache
_cache_dirty = False

CACHE_FILE = os.path.join(BASE_DIR, "models", "ref_embedding_cache.pkl")
DOC_CACHE_FILE = os.path.join(BASE_DIR, "models", "doc_embedding_cache.pkl")

def load_disk_cache():
    """Load persisted reference embeddings from disk into memory cache at startup."""
    # Load sentence-level cache
    if os.path.exists(CACHE_FILE):
        try:
            with open(CACHE_FILE, "rb") as f:
                disk_data = pickle.load(f)
            for key, (sents, emb_np) in disk_data.items():
                emb_tensor = torch.tensor(emb_np, dtype=torch.float32, device=device)
                _ref_embedding_cache[key] = (sents, emb_tensor)
            logger.info(f"Loaded {len(_ref_embedding_cache)} cached reference sentence embeddings from disk.")
        except Exception as e:
            logger.error(f"Failed to load sentence-level disk cache: {e}")
    else:
        logger.info("No sentence-level disk cache found yet -- starting with empty reference cache.")
    
    # Load document-level cache
    if os.path.exists(DOC_CACHE_FILE):
        try:
            with open(DOC_CACHE_FILE, "rb") as f:
                disk_data = pickle.load(f)
            for key, emb_np in disk_data.items():
                _doc_embedding_cache[key] = emb_np  # Store as numpy array
            logger.info(f"Loaded {len(_doc_embedding_cache)} cached document embeddings from disk.")
        except Exception as e:
            logger.error(f"Failed to load document-level disk cache: {e}")
    else:
        logger.info("No document-level disk cache found yet -- starting with empty doc cache.")

def save_disk_cache():
    """Persist the current in-memory reference embedding cache to disk."""
    try:
        # Save sentence-level cache
        disk_data = {}
        for key, (sents, emb_tensor) in _ref_embedding_cache.items():
            emb_np = emb_tensor.cpu().numpy() if torch.is_tensor(emb_tensor) else emb_tensor
            disk_data[key] = (sents, emb_np)
        with open(CACHE_FILE, "wb") as f:
            pickle.dump(disk_data, f)
        logger.info(f"Saved {len(disk_data)} sentence-level embeddings to disk cache.")
        
        # Save document-level cache
        doc_disk_data = dict(_doc_embedding_cache)
        with open(DOC_CACHE_FILE, "wb") as f:
            pickle.dump(doc_disk_data, f)
        logger.info(f"Saved {len(doc_disk_data)} document-level embeddings to disk cache.")
    except Exception as e:
        logger.error(f"Failed to save disk cache: {e}")

def get_ref_embeddings(text):
    """Get sentence embeddings for a reference document, using LRU cache."""
    global _cache_dirty

    cache_key = text[:200]

    if cache_key not in _ref_embedding_cache:
        # Evict oldest entry if cache is full
        if len(_ref_embedding_cache) >= MAX_CACHE_SIZE:
            _ref_embedding_cache.popitem(last=False)

        clean = feature_utils.strip_metadata(text)
        sents = feature_utils.split_sentences(clean)

        if not sents:
            sents = feature_utils.split_sentences(text)

        if not sents:
            sents = [text]

        _ref_embedding_cache[cache_key] = (
            sents,
            similarity_model.encode(
                sents,
                convert_to_tensor=True,
                show_progress_bar=False
            )
        )

        _cache_dirty = True

    else:
        _ref_embedding_cache.move_to_end(cache_key)

    return _ref_embedding_cache[cache_key]

def get_doc_embedding(text):
    """Get document-level embedding with LRU cache."""
    global _cache_dirty

    cache_key = text[:200]

    if cache_key not in _doc_embedding_cache:
        # Evict oldest entry if cache is full
        if len(_doc_embedding_cache) >= MAX_CACHE_SIZE:
            _doc_embedding_cache.popitem(last=False)

        # Encode document-level embedding
        emb = similarity_model.encode([text], convert_to_tensor=False)[0]
        _doc_embedding_cache[cache_key] = emb
        _cache_dirty = True
    else:
        _doc_embedding_cache.move_to_end(cache_key)

    return _doc_embedding_cache[cache_key]

load_disk_cache()

print("All models loaded successfully! Server is ready.")

def get_effective_similarity(proportion_score, max_sentence_score):
    """
    Compute the final similarity score shown to the user.
    - If max sentence score >= 0.90 (near-exact match found): boost the score
    - Otherwise: use proportion score as-is
    """
    if max_sentence_score is not None and max_sentence_score >= 0.90:
        # Near-exact sentence found — blend proportion + max
        boosted = (proportion_score * 0.4) + (max_sentence_score * 0.6)
        return min(1.0, boosted)
    return proportion_score


def clean_extracted_text(text):
    """
    Clean PDF extracted text — remove short lines (headers, footers, page numbers),
    then strip author metadata to prevent false high similarity.
    """
    lines = text.split('\n')
    clean_lines = []
    for line in lines:
        line = line.strip()
        words = line.split()
        if len(words) >= 6 and len(re.sub(r'[^a-zA-Z ]', '', line)) > 20:
            clean_lines.append(line)
    cleaned = ' '.join(clean_lines)
    return feature_utils.strip_metadata(cleaned)


# Max words of the abstract / opening text used for the READINESS feature.
# The XGBoost model was trained on short title+abstract records, so the
# max-sentence-similarity fed to it must come from a comparably short text.
MAX_COMPARE_WORDS = 400

def extract_compare_text(raw_text, full_text):
    """
    Pick the PDF's abstract to use for the readiness feature.
    Fallback: first MAX_COMPARE_WORDS words of the cleaned text.
    """
    candidates = re.findall(
        r'\babstract\b\s*[:\-]?\s*(.+?)(?=\bkey\s*words?\b|\bintroduction\b|\bchapter\s+(?:1|i|one)\b|$)',
        raw_text, flags=re.I | re.S
    )
    # drop table-of-contents matches (dotted leaders, too short)
    candidates = [c for c in candidates if len(c.split()) >= 60 and '.....' not in c]
    if candidates:
        best = max(candidates, key=lambda c: len(c.split()))
        return ' '.join(best.split()[:MAX_COMPARE_WORDS])
    return ' '.join(full_text.split()[:MAX_COMPARE_WORDS])


def _ocr_single_page(page_png_bytes):
    """OCR a single rendered page (PNG bytes -> text)."""
    img = Image.open(io.BytesIO(page_png_bytes))
    return pytesseract.image_to_string(img)


def compute_document_similarity(submitted_text, existing_texts, existing_embeddings=None, existing_titles=None, threshold=0.75, readiness_text=None):
    """
    Computes document-level similarity as the PROPORTION of submitted
    sentences that are highly similar to the reference document.

    submitted_text  - the FULL text; every sentence is scanned for matches
    readiness_text  - optional short text (abstract / opening words) used
                      ONLY for overall_max (the XGBoost feature) and for the
                      document-level embedding that picks the top candidates.
                      If None, submitted_text is used for everything.

    Returns:
        best_score        - proportion of matched sentences (shown to the user)
        best_max_sentence - max sentence similarity of the best-proportion doc
                            (computed over the full text; drives the 0.90 boost)
        best_idx          - index of the most similar existing document
        best_matches      - matched sentence pairs
        new_embedding     - document-level embedding (of readiness_text if given)
        overall_max       - highest sentence-level cosine similarity across ALL
                            candidates, computed on readiness_text if given
                            (this is the feature the XGBoost model was trained on)
    """
    t_start = time.time()

    if not existing_texts:
        new_embedding = similarity_model.encode([submitted_text], convert_to_tensor=False)[0]
        return 0.0, 0.0, None, [], new_embedding, 0.0

    submitted_clean = feature_utils.strip_metadata(submitted_text)
    submitted_sentences = feature_utils.split_sentences(submitted_clean)
    if not submitted_sentences:
        submitted_sentences = feature_utils.split_sentences(submitted_text)
    if not submitted_sentences:
        submitted_sentences = [submitted_text]

    # Drop junk sentences (page numbers, reference fragments, TOC lines)
    filtered_sentences = [s for s in submitted_sentences if len(s.split()) >= MIN_SENTENCE_WORDS]
    if filtered_sentences:
        submitted_sentences = filtered_sentences

    t_split_done = time.time()
    logger.info(f"[TIMING] Split submitted text into {len(submitted_sentences)} sentences: {t_split_done - t_start:.2f}s")

    # Document-level embedding: use the abstract when available so the
    # coarse filter picks candidates by the abstract, not the cover page
    embed_source = readiness_text if readiness_text else submitted_text
    new_embedding = similarity_model.encode([embed_source], convert_to_tensor=False)[0]
    t_new_emb_done = time.time()
    logger.info(f"[TIMING] Encode submitted doc-level embedding: {t_new_emb_done - t_split_done:.2f}s")

    sub_emb = similarity_model.encode(submitted_sentences, convert_to_tensor=True, batch_size=64)
    t_sub_emb_done = time.time()
    logger.info(f"[TIMING] Encode {len(submitted_sentences)} submitted sentences: {t_sub_emb_done - t_new_emb_done:.2f}s")

    # Sentence embeddings for the readiness feature (abstract only)
    if readiness_text:
        ready_sentences = feature_utils.split_sentences(
            feature_utils.strip_metadata(readiness_text)
        ) or [readiness_text]
        ready_emb = similarity_model.encode(ready_sentences, convert_to_tensor=True, batch_size=64)
        logger.info(f"[READINESS DEBUG] readiness feature uses {len(ready_sentences)} abstract sentences")
    else:
        ready_emb = sub_emb

    total_sentences = len(submitted_sentences)
    n = len(existing_texts)

    if n < FULL_SCAN_THRESHOLD:
        candidate_indices = list(range(n))
        logger.info(f"Similarity check: full scan ({n} records, below threshold of {FULL_SCAN_THRESHOLD})")
    else:
        t_coarse_start = time.time()

        new_emb_tensor = torch.tensor(new_embedding, dtype=torch.float32)
        doc_sims = []

        for idx in range(n):
            emb = get_doc_embedding(existing_texts[idx])
            emb_tensor = torch.tensor(emb, dtype=torch.float32)
            sim = float(util.cos_sim(new_emb_tensor, emb_tensor))
            doc_sims.append((idx, sim))

        doc_sims.sort(key=lambda x: x[1], reverse=True)
        candidate_indices = [idx for idx, _ in doc_sims[:COARSE_TOP_K]]
        t_coarse_done = time.time()
        logger.info(f"[TIMING] Coarse filter ({n} records) -> top {len(candidate_indices)}: {t_coarse_done - t_coarse_start:.2f}s")

    best_score          = 0.0
    best_max_sentence   = 0.0
    best_idx            = None
    best_matches        = []
    overall_max         = 0.0   # highest readiness-feature similarity across all candidates

    t_detailed_start = time.time()
    for c_num, idx in enumerate(candidate_indices):
        t_cand_start = time.time()
        existing_text = existing_texts[idx]

        ref_sentences, ref_emb = get_ref_embeddings(existing_text)
        t_ref_emb_done = time.time()

        scores = util.cos_sim(sub_emb, ref_emb)

        matches     = []
        doc_max_sen = 0.0
        for i in range(total_sentences):
            s_best = float(torch.max(scores[i]))
            if s_best > doc_max_sen:
                doc_max_sen = s_best
            if s_best >= threshold:
                s_idx = int(torch.argmax(scores[i]))
                matches.append({
                    "submitted": submitted_sentences[i],
                    "reference": ref_sentences[s_idx],
                    "score":     round(s_best, 4)
                })

        # Readiness feature: max similarity of the abstract (or the whole
        # text if no separate readiness_text was given)
        ready_max = float(util.cos_sim(ready_emb, ref_emb).max())
        if ready_max > overall_max:
            overall_max = ready_max

        doc_score = len(matches) / total_sentences if total_sentences > 0 else 0.0

        if doc_score > best_score:
            best_score        = doc_score
            best_max_sentence = doc_max_sen
            best_idx          = idx
            best_matches      = sorted(matches, key=lambda x: x["score"], reverse=True)

        t_cand_done = time.time()
        logger.info(
            f"[TIMING] Candidate {c_num+1}/{len(candidate_indices)} (idx={idx}, "
            f"{len(ref_sentences)} ref sentences): "
            f"ref_embed={t_ref_emb_done - t_cand_start:.2f}s, "
            f"scoring={t_cand_done - t_ref_emb_done:.2f}s, "
            f"total={t_cand_done - t_cand_start:.2f}s"
        )

    t_detailed_done = time.time()
    logger.info(f"[TIMING] All {len(candidate_indices)} candidates detailed compare: {t_detailed_done - t_detailed_start:.2f}s")
    logger.info(f"[READINESS DEBUG] overall_max_sentence_similarity={overall_max:.4f}")

    if best_idx is not None and total_sentences < MIN_SENTENCES_FOR_FULL_CONFIDENCE:
        confidence_factor = total_sentences / MIN_SENTENCES_FOR_FULL_CONFIDENCE
        original_score = best_score
        best_score = best_score * confidence_factor
        logger.info(
            f"Low sentence count ({total_sentences}/{MIN_SENTENCES_FOR_FULL_CONFIDENCE}) -- "
            f"scaling proportion score {original_score:.4f} -> {best_score:.4f}"
        )

    t_end = time.time()
    logger.info(f"[TIMING] TOTAL compute_document_similarity: {t_end - t_start:.2f}s")

    global _cache_dirty

    if _cache_dirty:
        save_disk_cache()
        _cache_dirty = False

    return best_score, best_max_sentence, best_idx, best_matches, new_embedding, overall_max


# ENDPOINT 1: JSON-based prediction (title text field at Abstract text field)
@app.route("/predict", methods=["POST"])
def predict():
    try:
        logger.info("[ENDPOINT] /predict called")
        data = request.get_json()
        if not data:
            return jsonify({"error": "No JSON data provided", "status": "Failed"}), 400
        
        title = data.get("title", "").strip()
        description = data.get("description", "").strip()
        existing_abstracts = data.get("existing_abstracts", [])
        existing_embeddings_raw = data.get("existing_embeddings", None)

        # NOTE: per the app's actual flow, /predict is the FALLBACK path
        # used specifically when there is NO project_file (that's why
        # title/description are required here -- they're what the
        # similarity model falls back to). So project_file_present
        # defaults to False here, not True. The PHP frontend can still
        # override this explicitly if that assumption is ever wrong.
        # application_form_present has no such implied default, so it
        # still needs to come from the PHP frontend; assumed True
        # (complete) if not sent.
        project_file_present = parse_bool_flag(data.get("project_file_present"), default=True)
        application_form_present = parse_bool_flag(data.get("application_form_present"), default=True)
        campus_present = parse_bool_flag(data.get("campus_present"), default=True)
        department_present = parse_bool_flag(data.get("department_present"), default=True)

        if not title and not description:
            return jsonify({"error": "Both title and description are empty", "status": "Failed"}), 400
        
        existing_abstracts = [a.strip() for a in existing_abstracts if isinstance(a, str) and a.strip()]
        full_text = f"{title}. {description}".strip()
        
        # Convert None entries to None (kept), rest passed as-is
        existing_embeddings = existing_embeddings_raw if isinstance(existing_embeddings_raw, list) else None
        
        proportion_score, max_sentence_score, similar_idx, sentence_matches, new_embedding, overall_max = compute_document_similarity(
            full_text, existing_abstracts, existing_embeddings
        )
        effective_similarity = get_effective_similarity(proportion_score, max_sentence_score)

        similar_to = None
        if similar_idx is not None:
            similar_to = existing_abstracts[similar_idx][:100] + "..."

        # Model was trained on max sentence similarity, so feed it that
        readiness_score = compute_readiness_score(
            effective_similarity, project_file_present, application_form_present,
            campus_present, department_present
        )
        readiness_factors = explain_readiness(
            effective_similarity, project_file_present, application_form_present,
            campus_present, department_present
        )

        return jsonify({
            "similarity_score": round(effective_similarity, 4),
            "most_similar_abstract": similar_to,
            "matched_sentences": sentence_matches,
            "total_flagged_sentences": len(sentence_matches),
            "readiness_score": round(readiness_score, 4),
            "readiness_interpretation": feature_utils.get_readiness_interpretation(readiness_score),
            "readiness_factors": readiness_factors,
            "new_document_embedding": [float(x) for x in new_embedding] if new_embedding is not None else [],
            "max_sentence_similarity": round(overall_max, 4),
            "status": "Success"
        })
        
    except Exception as e:
        logger.error(f"Error in prediction: {str(e)}", exc_info=True)
        return jsonify({"error": str(e), "status": "Failed"}), 500


# ENDPOINT 2: PDF-based prediction — returns JSON
@app.route("/predict-pdf", methods=["POST"])
def predict_pdf():
    try:
        logger.info("[ENDPOINT] /predict-pdf called")
        pdf_file = request.files.get("file")
        
        if not pdf_file:
            return jsonify({"error": "No PDF file provided", "status": "Failed"}), 400
        
        # Validate PDF Size
        pdf_bytes = pdf_file.read()
        if len(pdf_bytes) > MAX_PDF_SIZE:
            return jsonify({"error": f"PDF too large (max {MAX_PDF_SIZE//1024//1024}MB)", "status": "Failed"}), 413
        
        # Parse existing_abstracts from form data-
        existing_abstracts = []
        i = 0
        while True:
            val = request.form.get(f"existing_abstracts[{i}]")
            if val is None:
                break
            existing_abstracts.append(val)
            i += 1
        
        # Parse existing_titles from form data
        existing_titles = []
        i = 0
        while True:
            val = request.form.get(f"existing_titles[{i}]")
            if val is None:
                break
            existing_titles.append(val)
            i += 1
        
        # Parse cached embeddings from form data
        existing_embeddings = []
        i = 0
        while True:
            val = request.form.get(f"existing_embeddings[{i}]")
            if val is None:
                break
            if val.strip():  # Has cached embedding
                existing_embeddings.append(json.loads(val))
            else:  # Empty = needs encoding
                existing_embeddings.append(None)
            i += 1

        # project_file is implicitly present -- this endpoint only runs
        # when a PDF was actually uploaded (checked above). application_form
        # is a separate document, so the PHP frontend must tell us via this
        # form field whether it was also uploaded in the same submission.
        project_file_present = True
        application_form_present = parse_bool_flag(
            request.form.get("application_form_present"), default=True
        )
        campus_present = parse_bool_flag(request.form.get("campus_present"), default=True)
        department_present = parse_bool_flag(request.form.get("department_present"), default=True)

        # Extract + Clean text from PDF
        doc = pymupdf.open(stream=pdf_bytes, filetype="pdf")
        
        raw_text = ""
        for page in doc:
            raw_text += page.get_text()
        doc.close()
        
        if not raw_text.strip():
            # OCR fallback para sa scanned PDFs
            try:
                raw_text = ""
                doc2 = pymupdf.open(stream=pdf_bytes, filetype="pdf")
                page_images = []
                for page in doc2:
                    pix = page.get_pixmap(dpi=OCR_DPI)
                    page_images.append(pix.tobytes("png"))
                doc2.close()

                with ThreadPoolExecutor(max_workers=OCR_MAX_WORKERS) as executor:
                    page_texts = list(executor.map(_ocr_single_page, page_images))
                raw_text = "".join(page_texts)
            except Exception as ocr_err:
                logger.error(f"OCR failed: {ocr_err}")
            
            if not raw_text.strip():
                return jsonify({"error": "Could not extract text from PDF", "status": "Failed"}), 400
        
        # Clean the extracted text
        full_text = clean_extracted_text(raw_text)
        
        # Fallback to raw if cleaning removed too much
        if len(full_text.strip()) < 100:
            full_text = raw_text

        # Abstract (or opening words) -> used ONLY for the readiness feature
        compare_text = extract_compare_text(raw_text, full_text)
        logger.info(f"[COMPARE] readiness text = {len(compare_text.split())} words, full text = {len(full_text.split())} words")
        logger.info(f"[COMPARE] preview: {compare_text[:300]}")
        
        # Similarity Analysis (SBERT, sentence-level): full text is scanned,
        # abstract drives the readiness feature
        proportion_score, max_sentence_score, similar_idx, sentence_matches, new_embedding, overall_max = compute_document_similarity(
            full_text, existing_abstracts, existing_embeddings, existing_titles,
            readiness_text=compare_text
        )
        effective_similarity = get_effective_similarity(proportion_score, max_sentence_score)

        similar_to = None
        most_similar_title = None
        if similar_idx is not None:
            similar_to = existing_abstracts[similar_idx][:100] + "..."
            if existing_titles and similar_idx < len(existing_titles):
                most_similar_title = existing_titles[similar_idx]

        # Use the trained XGBoost model (2 features: similarity + completeness)
        readiness_score = compute_readiness_score(
            effective_similarity, project_file_present, application_form_present,
            campus_present, department_present
        )
        readiness_factors = explain_readiness(
            effective_similarity, project_file_present, application_form_present,
            campus_present, department_present
        )
        
        # Return JSON
        return jsonify({
            "similarity_score": round(effective_similarity, 4),
            "most_similar_title": most_similar_title,
            "most_similar_abstract": similar_to,
            "matched_sentences": sentence_matches,
            "total_flagged_sentences": len(sentence_matches),
            "readiness_score": round(float(readiness_score), 4),
            "readiness_interpretation": feature_utils.get_readiness_interpretation(readiness_score),
            "readiness_factors": readiness_factors,
            "extracted_text": full_text,
            "new_document_embedding": [float(x) for x in new_embedding] if new_embedding is not None else [],
            "max_sentence_similarity": round(overall_max, 4),
            "status": "Success"
        })
        
    except Exception as e:
        logger.error(f"Error in PDF prediction: {str(e)}", exc_info=True)
        return jsonify({"error": str(e), "status": "Failed"}), 500

# ENDPOINT: Warm/precompute reference embeddings cache
@app.route("/warm-cache", methods=["POST"])
def warm_cache():
    """
    Pre-compute and cache sentence embeddings for existing documents.
    Call this once (or after adding new records) so live similarity
    searches don't have to encode long documents on the fly.

    Expects JSON: { "documents": ["full text of doc 1", "full text of doc 2", ...] }
    """
    try:
        data = request.get_json()
        if not data or "documents" not in data:
            return jsonify({"error": "Provide a 'documents' list of full texts", "status": "Failed"}), 400

        documents = data["documents"]
        if not isinstance(documents, list):
            return jsonify({"error": "'documents' must be a list of strings", "status": "Failed"}), 400

        already_cached = 0
        newly_cached = 0
        errors = 0

        for text in documents:
            if not isinstance(text, str) or not text.strip():
                continue
            cache_key = text[:200]
            if cache_key in _ref_embedding_cache:
                already_cached += 1
                continue
            try:
                get_ref_embeddings(text)
                newly_cached += 1
            except Exception as e:
                logger.error(f"Failed to embed document during warm-cache: {e}")
                errors += 1

        save_disk_cache()

        return jsonify({
            "status": "Success",
            "already_cached": already_cached,
            "newly_cached": newly_cached,
            "errors": errors,
            "total_cached_now": len(_ref_embedding_cache)
        })

    except Exception as e:
        logger.error(f"Error in warm-cache: {str(e)}", exc_info=True)
        return jsonify({"error": str(e), "status": "Failed"}), 500

# ENDPOINT 3: Readiness-only re-scoring (for exact file-hash matches)
@app.route("/predict-readiness-only", methods=["POST"])
def predict_readiness_only():
    try:
        data = request.get_json()
        if not data:
            return jsonify({"error": "No JSON data provided", "status": "Failed"}), 400

        full_text = (data.get("full_text") or "").strip()

        # similarity_score = the same number shown to the user
        effective_similarity = float(
            data.get("similarity_score", data.get("max_sentence_similarity", 1.0))
        )

        project_file_present = parse_bool_flag(data.get("project_file_present"), default=True)
        application_form_present = parse_bool_flag(data.get("application_form_present"), default=True)
        campus_present = parse_bool_flag(data.get("campus_present"), default=True)
        department_present = parse_bool_flag(data.get("department_present"), default=True)

        if not full_text:
            return jsonify({"error": "full_text is required", "status": "Failed"}), 400

        # Trained XGBoost model (2 features: similarity + completeness)
        readiness_score = compute_readiness_score(
            effective_similarity, project_file_present, application_form_present,
            campus_present, department_present
        )
        readiness_factors = explain_readiness(
            effective_similarity, project_file_present, application_form_present,
            campus_present, department_present
        )
        return jsonify({
            "readiness_score": round(readiness_score, 4),
            "readiness_interpretation": feature_utils.get_readiness_interpretation(readiness_score),
            "readiness_factors": readiness_factors,
            "status": "Success"
        })

    except Exception as e:
        logger.error(f"Error in readiness-only prediction: {str(e)}", exc_info=True)
        return jsonify({"error": str(e), "status": "Failed"}), 500


# UTILITY ROUTES
@app.route("/ping")
def ping():
    return jsonify({"status": "ML API is running!", "device": str(device)})

@app.route("/health")
def health():
    return jsonify({
        "status": "healthy",
        "models_loaded": {
            "similarity_model": similarity_model is not None,
            "readiness_model": readiness_model is not None,
            "readiness_calculation": "xgboost_model (2 features: max sentence similarity + completeness)"
        },
        "device": str(device)
    })

if __name__ == "__main__":
    try:
        from waitress import serve
        print("ITSO Custom AI Models is now running via Waitress...")
        print("Listening on http://0.0.0.0:5000")
        serve(app, host="0.0.0.0", port=5000, threads=10, connection_limit=200)
    except ImportError:
        print("Waitress not found. Installing it now...")
        app.run(host="0.0.0.0", port=5000, debug=False)