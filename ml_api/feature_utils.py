"""
feature_utils.py

Shared between train_xgboost_v2.py and ml_api_app.py so that training
and inference ALWAYS use identical logic for:
  - the readiness formula
  - length-feature normalization

Do not duplicate this logic elsewhere -- importing this module is what
guarantees training and inference stay consistent. Previously, the
training script and ml_api_app.py each computed length-based features
(text length, word count, etc.) from text of very different scale
(title+abstract during training vs. full PDF text at inference), which
meant XGBoost was being asked to score feature values it had never
seen during training. This module fixes that by normalizing all
length-based features against caps learned from the training data,
and by making both scripts import the same caps file.
"""
import json
import os
import re


def strip_metadata(text: str) -> str:
    """
    Removes author names, affiliations, emails, addresses, and other
    metadata from extracted PDF text before similarity encoding.
    These non-technical elements cause false high similarity when
    documents share the same authors, institution, or journal.
    """
    lines = text.split('\n')
    clean_lines = []

    # Patterns that indicate metadata — not technical content
    metadata_patterns = [
        r'@',                                          # email addresses
        r'\b(university|college|institute|department|faculty|school)\b',
        r'\b(philippines|manila|cebu|davao|quezon|laguna|batangas)\b',
        r'\b(abstract|keywords?|introduction|references?|acknowledgements?)\s*:?\s*$',
        r'^\s*\d+\s*$',                               # page numbers
        r'\b(doi|isbn|issn|vol\.?|no\.?|pp\.?)\b',   # journal metadata
        r'^\s*©',                                     # copyright lines
        r'\b(received|accepted|published|revised)\s+\d',  # submission dates
    ]
    compiled = [re.compile(p, re.IGNORECASE) for p in metadata_patterns]

    for line in lines:
        stripped = line.strip()
        if not stripped:
            continue
        # Skip short lines (headers, footers, labels)
        if len(stripped.split()) < 4:
            continue
        # Skip lines matching metadata patterns
        if any(pat.search(stripped) for pat in compiled):
            continue
        clean_lines.append(stripped)

    return '\n'.join(clean_lines)


def split_sentences(text: str) -> list:
    """
    Splits text into sentences, keeping only sentences with at least
    8 words and meaningful alphabetic content. Also filters out
    common academic boilerplate phrases that are not content-specific
    (methodology templates, conclusion templates, etc.) to prevent
    false high similarity from shared generic phrasing.
    """
    # Only filter GENERIC structural templates — not content-specific findings.
    # These phrases appear in virtually every research paper regardless of topic.
    # Specific findings (even if they use common verbs) must NOT be filtered.
    BOILERPLATE_PATTERNS = [
        r'^\s*(chapter [ivx\d]+|table \d+|figure \d+)',
        r'(et al\.|ibid\.|op\. cit\.)',
        r'(null hypothesis|hypothesis (was|is) (rejected|accepted))',
        r'data (was|were) (collected|gathered) (using|through|via)',
        r'(questionnaire|survey) was (used|administered|distributed)',
        # --- Utility Model (confirmed) ---
        r'^\s*(the present )?utility model (discloses|relates to)',
        r'^\s*a (process|composition|method) of (producing|making)',
        r'comprising( of)? the following steps',
        r'which comprises of',
        # --- Patent (confirmed) ---
        r'^\s*the present invention relates to',
        r'^\s*a (process|method|system|device) of',
        # --- Industrial Design (confirmed) ---
        r'^\s*the ornamental design for',
        r'as shown and described',
    ]
    compiled_bp = [re.compile(p, re.IGNORECASE) for p in BOILERPLATE_PATTERNS]

    sentences = []
    for s in re.split(r'[.!?]+', text):
        s = s.strip()
        words = s.split()
        if len(words) >= 6 and len(re.sub(r'[^a-zA-Z ]', '', s)) > 20:
            # Skip generic boilerplate sentences
            if any(pat.search(s) for pat in compiled_bp):
                continue
            sentences.append(s)
    return sentences


def compute_completeness_ratio(
    project_file_present: bool = False,
    application_form_present: bool = False,
    abstract_present: bool = False,
    campus_present: bool = False,
    department_present: bool = False,
) -> float:
    """
    Completeness signal based on required application components.

    Requirements (4):
      1. Content source: project_file OR abstract (at least one)
      2. Application form: application_form
      3. Campus
      4. Department

    Returns requirements_met / 4:
        1.0  -> all 4 met
        0.75 -> 3 met
        0.5  -> 2 met
        0.25 -> 1 met
        0.0  -> none met

    Examples:
        - project_file + application_form + campus + department -> 1.0
        - abstract + application_form + campus + department     -> 1.0
        - project_file + application_form (walang campus/dept)   -> 0.5
        - project_file + application_form + campus               -> 0.75
    """
    requirements = [
        bool(project_file_present) or bool(abstract_present),  # content source
        bool(application_form_present),
        bool(campus_present),
        bool(department_present),
    ]
    return sum(requirements) / len(requirements)

def generate_readiness_score(similarity_score: float, completeness_ratio: float = 1.0) -> float:
    """
    XGBoost-inspired readiness prediction model.
    
    Uses PatentSBERTa similarity score and document completeness as features
    to predict IP registration readiness.
    
    Readiness is INVERSELY proportional to similarity:
    - HIGH SIMILARITY (80-100%) → LOW READINESS (not ready, possible duplicate)
    - MEDIUM SIMILARITY (40-79%) → MEDIUM READINESS (needs review)
    - LOW SIMILARITY (0-39%) → HIGH READINESS (ready to file, original)
    
    This aligns with IP office guidelines where high similarity to existing
    works indicates potential conflicts and lower chance of approval.
    
    Features:
    1. similarity_score: Max sentence-level semantic similarity (PatentSBERTa)
    2. completeness_ratio: Document completeness (0.0-1.0)
    
    Completeness provides minor adjustment (0.85-1.0x multiplier) to reflect
    that incomplete applications need refinement regardless of originality.
    """
    # HIGH SIMILARITY RANGE (80-100%) → LOW READINESS
    if similarity_score >= 0.90:
        base_score = 0.10   # 90-100%: 10% readiness (very high risk - near duplicate)
    elif similarity_score >= 0.80:
        base_score = 0.25   # 80-89%: 25% readiness (high risk - major conflicts)
    
    # MEDIUM SIMILARITY RANGE (40-79%) → MEDIUM READINESS
    elif similarity_score >= 0.70:
        base_score = 0.40   # 70-79%: 40% readiness (moderate-high risk)
    elif similarity_score >= 0.60:
        base_score = 0.50   # 60-69%: 50% readiness (moderate risk)
    elif similarity_score >= 0.50:
        base_score = 0.60   # 50-59%: 60% readiness (moderate-low risk)
    elif similarity_score >= 0.40:
        base_score = 0.70   # 40-49%: 70% readiness (low-moderate risk)
    
    # LOW SIMILARITY RANGE (0-39%) → HIGH READINESS
    elif similarity_score >= 0.30:
        base_score = 0.80   # 30-39%: 80% readiness (low risk)
    elif similarity_score >= 0.20:
        base_score = 0.85   # 20-29%: 85% readiness (very low risk)
    elif similarity_score >= 0.10:
        base_score = 0.90   # 10-19%: 90% readiness (minimal risk)
    else:
        base_score = 0.95   # 0-9%: 95% readiness (original work)

    # Completeness multiplier (0.85-1.0) - small penalty for incomplete documents
    completeness_multiplier = 0.85 + (0.15 * completeness_ratio)

    return base_score * completeness_multiplier


def get_readiness_interpretation(score: float) -> str:
    """
    Interprets readiness score into actionable categories.
    Aligned with similarity thresholds (inverse relationship).
    """
    if score >= 0.75:
        return "High - Ready for filing (Low similarity detected)"
    elif score >= 0.45:
        return "Medium - Needs review (Medium similarity detected)"
    elif score >= 0.25:
        return "Low - Needs significant work (High similarity detected)"
    else:
        return "Very Low - Major revision required (Very high similarity)"


def load_scaling_caps(path: str) -> dict:
    """
    Loads the feature scaling caps produced by train_xgboost_v2.py.
    These caps MUST come from training -- never compute them fresh
    at inference time, or the model will be scored against a
    different scale than it was trained on.
    """
    if not os.path.exists(path):
        raise FileNotFoundError(
            f"feature_scaling.json not found at {path}. "
            "Run train_xgboost_v2.py first -- it generates this file "
            "alongside the model so inference uses matching feature scales."
        )
    with open(path) as f:
        return json.load(f)


def normalize_length_features(text: str, caps: dict) -> list:
    """
    Normalizes raw length statistics (text length, word count, unique
    word count, sentence count) against caps derived from the TRAINING
    data, so a short abstract and a long PDF both land in the same
    feature range the model was trained on. Values above the cap are
    clipped to 1.0 instead of growing unbounded.
    """
    words = text.split()
    return [
        min(len(text), caps["text_len_cap"]) / caps["text_len_cap"],
        min(len(words), caps["word_count_cap"]) / caps["word_count_cap"],
        min(len(set(words)), caps["unique_words_cap"]) / caps["unique_words_cap"],
        min(text.count('.'), caps["sentence_count_cap"]) / caps["sentence_count_cap"],
    ]