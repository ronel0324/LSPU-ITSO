#!/usr/bin/env python3
"""
PDF Highlight Generator - OPTIMIZED VERSION
Adds yellow and blue highlights to PDF based on sentence matches
"""

import sys
import json
import fitz  # PyMuPDF
from pathlib import Path

def highlight_pdf(pdf_path, ml_sentences, chair_sentences, output_path):
    """
    Add highlights to PDF file (OPTIMIZED - searches only relevant pages)
    """
    try:
        # Open PDF
        doc = fitz.open(pdf_path)
        
        # Colors
        yellow = (1, 0.98, 0.86)  # RGB for yellow highlight
        blue = (0.83, 0.93, 1)     # RGB for blue highlight
        
        highlight_count = {'ml': 0, 'chair': 0, 'ml_not_found': 0, 'chair_not_found': 0}
        
        # OPTIMIZATION: Limit number of sentences to process
        MAX_SENTENCES = 30  # Process only top 30 sentences
        ml_sentences = ml_sentences[:MAX_SENTENCES]
        chair_sentences = chair_sentences[:MAX_SENTENCES]
        
        # OPTIMIZATION: Extract all text first to find which pages contain sentences
        page_text_cache = {}
        page_normalized_cache = {}
        for page_num in range(len(doc)):
            page = doc[page_num]
            raw_text = page.get_text().lower()
            page_text_cache[page_num] = raw_text
            # Normalize whitespace for better matching
            page_normalized_cache[page_num] = ' '.join(raw_text.split())
        
        # Function to find sentence with FLEXIBLE search
        def find_and_highlight(page, search_text, color):
            """Search for sentence with multiple strategies"""
            
            # Clean and normalize search text
            search_clean = ' '.join(search_text.split())  # Remove extra whitespace
            
            # Strategy 1: EXACT match
            instances = page.search_for(search_clean)
            if instances:
                for inst in instances:
                    highlight = page.add_highlight_annot(inst)
                    highlight.set_colors(stroke=color)
                    highlight.set_opacity(0.5)
                    highlight.update()
                return len(instances)
            
            # Strategy 2: Try with normalized whitespace from PDF
            page_text = page.get_text()
            # Normalize both texts
            page_normalized = ' '.join(page_text.split())
            search_normalized = ' '.join(search_clean.split())
            
            if search_normalized.lower() in page_normalized.lower():
                # Text exists but with different formatting
                # Use word-by-word search
                words = search_clean.split()
                
                if len(words) >= 5:
                    # Search for first 5 words and last 5 words
                    first_chunk = ' '.join(words[:5])
                    last_chunk = ' '.join(words[-5:]) if len(words) > 5 else first_chunk
                    
                    first_inst = page.search_for(first_chunk)
                    last_inst = page.search_for(last_chunk)
                    
                    if first_inst and last_inst:
                        first_rect = first_inst[0]
                        last_rect = last_inst[-1]
                        
                        # Create merged rectangle
                        merged = fitz.Rect(
                            first_rect.x0,
                            min(first_rect.y0, last_rect.y0),
                            max(first_rect.x1, last_rect.x1),
                            max(first_rect.y1, last_rect.y1)
                        )
                        
                        highlight = page.add_highlight_annot(merged)
                        highlight.set_colors(stroke=color)
                        highlight.set_opacity(0.5)
                        highlight.update()
                        return 1
                    elif first_inst:
                        # Highlight at least the beginning
                        for inst in first_inst:
                            # Extend rectangle to cover more text
                            extended = fitz.Rect(
                                inst.x0, 
                                inst.y0, 
                                min(inst.x1 + 500, page.rect.width), 
                                min(inst.y1 + 80, page.rect.height)
                            )
                            highlight = page.add_highlight_annot(extended)
                            highlight.set_colors(stroke=color)
                            highlight.set_opacity(0.5)
                            highlight.update()
                        return len(first_inst)
                
                elif len(words) >= 3:
                    # For shorter sentences, use first 3 words
                    first_three = ' '.join(words[:3])
                    instances = page.search_for(first_three)
                    
                    if instances:
                        for inst in instances:
                            extended = fitz.Rect(
                                inst.x0, 
                                inst.y0, 
                                min(inst.x1 + 400, page.rect.width), 
                                min(inst.y1 + 60, page.rect.height)
                            )
                            highlight = page.add_highlight_annot(extended)
                            highlight.set_colors(stroke=color)
                            highlight.set_opacity(0.5)
                            highlight.update()
                        return len(instances)
            
            # Strategy 3: Try splitting by common breaks and searching each part
            # (for sentences that span multiple lines)
            if len(words) >= 10:
                mid_point = len(words) // 2
                first_half = ' '.join(words[:mid_point])
                second_half = ' '.join(words[mid_point:])
                
                first_inst = page.search_for(first_half)
                if first_inst:
                    for inst in first_inst:
                        extended = fitz.Rect(
                            inst.x0, 
                            inst.y0, 
                            min(inst.x1 + 600, page.rect.width), 
                            min(inst.y1 + 100, page.rect.height)
                        )
                        highlight = page.add_highlight_annot(extended)
                        highlight.set_colors(stroke=color)
                        highlight.set_opacity(0.5)
                        highlight.update()
                    return len(first_inst)
            
            return 0
        
        # Process ML sentences (yellow)
        for sentence in ml_sentences:
            search_text = sentence.strip()
            if len(search_text) < 10:
                continue
            
            found_on_page = False
            search_lower = search_text.lower()
            search_normalized = ' '.join(search_lower.split())[:150]  # Normalize whitespace
            
            # Find which pages might contain this sentence
            for page_num in range(len(doc)):
                page_text = page_text_cache[page_num]
                page_norm = page_normalized_cache[page_num]
                
                # Check both raw and normalized text
                if search_lower[:100] in page_text or search_normalized in page_norm:
                    page = doc[page_num]
                    count = find_and_highlight(page, search_text, yellow)
                    if count > 0:
                        highlight_count['ml'] += count
                        found_on_page = True
                        # Don't break - sentence might appear on multiple pages
            
            if not found_on_page:
                highlight_count['ml_not_found'] += 1
        
        # Process Chair sentences (blue) - with extra debugging
        for sentence in chair_sentences:
            search_text = sentence.strip()
            if len(search_text) < 10:
                continue
            
            found_on_page = False
            search_lower = search_text.lower()
            search_normalized = ' '.join(search_lower.split())
            
            # Use more aggressive search - check first 80 chars
            search_start = search_normalized[:80] if len(search_normalized) > 80 else search_normalized
            
            for page_num in range(len(doc)):
                page_text = page_text_cache[page_num]
                page_norm = page_normalized_cache[page_num]
                
                # Try multiple matching strategies
                if (search_lower[:100] in page_text or 
                    search_normalized[:150] in page_norm or
                    search_start in page_norm):
                    
                    page = doc[page_num]
                    count = find_and_highlight(page, search_text, blue)
                    if count > 0:
                        highlight_count['chair'] += count
                        found_on_page = True
            
            if not found_on_page:
                highlight_count['chair_not_found'] += 1
        
        # Save highlighted PDF
        doc.save(output_path, garbage=4, deflate=True, clean=True)
        doc.close()
        
        return {
            'status': 'success',
            'ml_highlights': highlight_count['ml'],
            'chair_highlights': highlight_count['chair'],
            'ml_not_found': highlight_count['ml_not_found'],
            'chair_not_found': highlight_count['chair_not_found'],
            'total_processed': len(ml_sentences) + len(chair_sentences),
            'output_file': output_path
        }
        
    except Exception as e:
        return {
            'status': 'error',
            'error': str(e)
        }

if __name__ == '__main__':
    if len(sys.argv) < 5:
        print(json.dumps({
            'status': 'error',
            'error': 'Usage: python generate_pdf_highlights.py <pdf_path> <ml_file> <chair_file> <output_path>'
        }))
        sys.exit(1)
    
    pdf_path = sys.argv[1]
    ml_file = sys.argv[2]
    chair_file = sys.argv[3]
    output_path = sys.argv[4]
    
    # Read JSON from files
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
    
    # Check if PDF exists
    if not Path(pdf_path).exists():
        print(json.dumps({
            'status': 'error',
            'error': f'PDF file not found: {pdf_path}'
        }))
        sys.exit(1)
    
    # Generate highlighted PDF
    result = highlight_pdf(pdf_path, ml_sentences, chair_sentences, output_path)
    
    # Output JSON result
    print(json.dumps(result))
