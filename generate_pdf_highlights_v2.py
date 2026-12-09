#!/usr/bin/env python3
"""
PDF Highlight Generator V2 (fixed)

Fixes vs. the previous version:
  1. Removed MAX_SENTENCES = 30 cap (this was why only the first 30 of 512
     flagged sentences were highlighted).
  2. Text is normalized (curly quotes, dashes, ligatures, nbsp, whitespace)
     before matching, so fewer sentences are skipped.
  3. If a sentence can't be found as one piece (line/page break, odd characters),
     the WHOLE sentence is highlighted chunk by chunk (not just first/last 5 words).
  4. Duplicate highlight boxes are skipped, and one annotation is added per
     sentence per page instead of one per box (faster, smaller PDF).
  5. Output JSON now also lists a few sentences that were not found, for debugging.

Usage:
  python generate_pdf_highlights_v2.py <pdf_path> <ml_file> <chair_file> <output_path>
"""

import sys
import json
import fitz  # PyMuPDF
from pathlib import Path

try:
    fitz.TOOLS.mupdf_display_errors(False)  # keep stdout clean for PHP's json_decode
except Exception:
    pass

# ---------------------------------------------------------------------------
# Text normalization
# ---------------------------------------------------------------------------
CHAR_MAP = str.maketrans({
    '\u2018': "'", '\u2019': "'", '\u201a': "'", '\u201b': "'",
    '\u201c': '"', '\u201d': '"', '\u201e': '"',
    '\u2010': '-', '\u2011': '-', '\u2012': '-', '\u2013': '-', '\u2014': '-', '\u2212': '-',
    '\u00a0': ' ', '\u2002': ' ', '\u2003': ' ', '\u2009': ' ', '\u200b': '',
    '\u00ad': '',  # soft hyphen
})
LIGATURES = (
    ('\ufb00', 'ff'), ('\ufb01', 'fi'), ('\ufb02', 'fl'),
    ('\ufb03', 'ffi'), ('\ufb04', 'ffl'),
)


def clean(text):
    """Normalize characters and whitespace (keeps case)."""
    text = text.translate(CHAR_MAP)
    for lig, rep in LIGATURES:
        text = text.replace(lig, rep)
    return ' '.join(text.split())


def norm(text):
    """Cleaned + lowercased, used for fast 'is it on this page?' checks."""
    return clean(text).lower()


# ---------------------------------------------------------------------------
# Matching helpers
# ---------------------------------------------------------------------------
CHUNK_WORDS = 6   # words per chunk in the fallback search
MIN_CHUNK = 3     # chunks shorter than this get merged into the previous one


def split_chunks(text):
    words = text.split()
    if not words:
        return []
    chunks = [words[i:i + CHUNK_WORDS] for i in range(0, len(words), CHUNK_WORDS)]
    if len(chunks) > 1 and len(chunks[-1]) < MIN_CHUNK:
        chunks[-2].extend(chunks.pop())
    return [' '.join(c) for c in chunks if len(c) >= MIN_CHUNK or len(chunks) == 1]


def search_variants(page, text):
    """Search the original text first, then the cleaned version."""
    quads = page.search_for(text, quads=True)
    if quads:
        return quads
    cleaned = clean(text)
    if cleaned != text:
        return page.search_for(cleaned, quads=True)
    return []


def find_quads(page, sentence):
    """
    Returns (quads, found_as_whole).
    First tries the whole sentence; if that fails, covers the sentence chunk by chunk.
    """
    quads = search_variants(page, sentence)
    if quads:
        return quads, True

    all_quads = []
    for chunk in split_chunks(sentence):
        all_quads.extend(search_variants(page, chunk))
    return all_quads, False


def quad_key(page_num, color_key, quad):
    r = quad.rect
    return (page_num, color_key, round(r.x0), round(r.y0), round(r.x1), round(r.y1))


# ---------------------------------------------------------------------------
# Main
# ---------------------------------------------------------------------------
def highlight_pdf(pdf_path, ml_sentences, chair_sentences, output_path):
    try:
        doc = fitz.open(pdf_path)

        yellow = (1, 1, 0)           # ML highlights
        blue = (0.60, 0.80, 1.0)     # Chairperson highlights (#99CCFF)

        YELLOW_OPACITY = 1.0
        BLUE_OPACITY = 0.6

        # Cache normalized text of every page once
        page_texts = [norm(doc[i].get_text()) for i in range(len(doc))]

        seen = set()  # avoid stacking identical highlight boxes

        def process(sentences, color, opacity, color_key):
            stats = {'quads': 0, 'full': 0, 'partial': 0, 'not_found': 0, 'missing': []}

            for sentence in sentences:
                if not isinstance(sentence, str):
                    continue

                clean_text = clean(sentence)
                if len(clean_text) < 10:
                    continue

                n_text = clean_text.lower()
                head = n_text[:60]
                tail = n_text[-60:]

                # Pages that contain the whole sentence; otherwise pages that contain
                # its beginning or end (sentence split across a line/page break).
                pages = [i for i, t in enumerate(page_texts) if n_text in t]
                if not pages:
                    pages = [i for i, t in enumerate(page_texts) if head in t or tail in t]

                found_whole = False
                found_any = False

                for page_num in pages:
                    page = doc[page_num]
                    quads, whole = find_quads(page, clean_text)

                    new_quads = []
                    for q in quads:
                        k = quad_key(page_num, color_key, q)
                        if k not in seen:
                            seen.add(k)
                            new_quads.append(q)

                    if new_quads:
                        annot = page.add_highlight_annot(new_quads)
                        if annot:
                            annot.set_colors(stroke=color)
                            annot.set_opacity(opacity)
                            annot.update()
                        stats['quads'] += len(new_quads)

                    if quads:
                        found_any = True
                        found_whole = found_whole or whole

                if found_whole:
                    stats['full'] += 1
                elif found_any:
                    stats['partial'] += 1
                else:
                    stats['not_found'] += 1
                    if len(stats['missing']) < 20:
                        stats['missing'].append(clean_text[:80])

            return stats

        ml = process(ml_sentences, yellow, YELLOW_OPACITY, 'ml')
        chair = process(chair_sentences, blue, BLUE_OPACITY, 'chair')

        doc.save(
            output_path,
            garbage=4,
            deflate=True,
            clean=True,
            pretty=True,
            encryption=fitz.PDF_ENCRYPT_KEEP
        )
        doc.close()

        return {
            'status': 'success',
            'ml_highlights': ml['quads'],
            'chair_highlights': chair['quads'],
            'ml_found_full': ml['full'],
            'ml_found_partial': ml['partial'],
            'ml_not_found': ml['not_found'],
            'chair_found_full': chair['full'],
            'chair_found_partial': chair['partial'],
            'chair_not_found': chair['not_found'],
            'ml_missing_samples': ml['missing'],
            'chair_missing_samples': chair['missing'],
            'total_processed': len(ml_sentences) + len(chair_sentences),
            'output_file': output_path
        }

    except Exception as e:
        return {
            'status': 'error',
            'error': str(e),
            'detail': str(e)
        }


if __name__ == '__main__':
    if len(sys.argv) < 5:
        print(json.dumps({
            'status': 'error',
            'error': 'Usage: python generate_pdf_highlights_v2.py <pdf_path> <ml_file> <chair_file> <output_path>'
        }))
        sys.exit(1)

    pdf_path = sys.argv[1]
    ml_file = sys.argv[2]
    chair_file = sys.argv[3]
    output_path = sys.argv[4]

    try:
        with open(ml_file, 'r', encoding='utf-8') as f:
            ml_sentences = json.load(f)
        with open(chair_file, 'r', encoding='utf-8') as f:
            chair_sentences = json.load(f)
    except (json.JSONDecodeError, FileNotFoundError) as e:
        print(json.dumps({
            'status': 'error',
            'error': f'Failed to read input files: {str(e)}'
        }))
        sys.exit(1)

    if not Path(pdf_path).exists():
        print(json.dumps({
            'status': 'error',
            'error': f'PDF file not found: {pdf_path}'
        }))
        sys.exit(1)

    result = highlight_pdf(pdf_path, ml_sentences, chair_sentences, output_path)
    print(json.dumps(result))