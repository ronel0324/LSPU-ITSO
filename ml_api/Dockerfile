FROM python:3.11-slim

# ---- System dependencies ----
# tesseract-ocr: required by pytesseract for scanned-PDF OCR
# libgl1 + libglib2.0-0: common runtime libs needed by pillow/pymupdf image handling
RUN apt-get update && apt-get install -y --no-install-recommends \
    tesseract-ocr \
    libgl1 \
    libglib2.0-0 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# ---- Python dependencies ----
# Install CPU-only torch first (much smaller than the default CUDA build)
RUN pip install --no-cache-dir torch --index-url https://download.pytorch.org/whl/cpu

COPY requirements-cpu.txt .
# Remove torch line from requirements-cpu.txt install (already installed above)
RUN sed -i '/^torch==/d' requirements-cpu.txt && \
    pip install --no-cache-dir -r requirements-cpu.txt

# ---- App code ----
COPY . .

# ---- Pre-download the SentenceTransformer model at build time ----
# This "bakes" the model into the image so the container doesn't need
# to hit HuggingFace on every cold start (faster + more reliable).
RUN python -c "from sentence_transformers import SentenceTransformer; SentenceTransformer('AI-Growth-Lab/PatentSBERTa')"

# Render provides the port via the $PORT env var at runtime
ENV PORT=5000
EXPOSE $PORT

CMD ["python", "ml_api_app.py"]
