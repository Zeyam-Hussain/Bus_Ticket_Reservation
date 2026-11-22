FROM python:3.12-slim

ARG EMBEDDING_MODEL=sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2
ENV EMBEDDING_MODEL=${EMBEDDING_MODEL}

WORKDIR /app
COPY requirements.txt ./
RUN pip install --no-cache-dir -r requirements.txt
ENV FASTEMBED_CACHE_PATH=/app/.fastembed
RUN python -c "import os; from fastembed import TextEmbedding; TextEmbedding(os.getenv('EMBEDDING_MODEL','sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2'), cache_dir='/app/.fastembed')"
COPY features.py main.py train.py llm.py rag.py rag_api.py ./
COPY kb/ ./kb/
COPY tests/ ./tests/
RUN python train.py

EXPOSE 8000
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "8000"]
