"""
سرویس Embedding برای «پایگاه دانش» (Step 16).

- stateless: فقط JSON برمی‌گرداند؛ هرگز به دیتابیس وصل نمی‌شود.
- احراز هویت: Bearer token (EMBEDDER_TOKEN یا همان KNOWLEDGE_EXTRACTOR_TOKEN).
- جدا از سرویس استخراج اجرا می‌شود (مدل سنگین است):
    uvicorn embedder:app --host 127.0.0.1 --port 8101

محیط:
  EMBEDDING_BACKEND   sentence-transformers (پیش‌فرض) | fake (تست)
  EMBEDDING_MODEL     پیش‌فرض BAAI/bge-m3 (۱۰۲۴ بعد؛ چندزبانه)
  EMBEDDING_DIMENSIONS باید با config/retrieval.php و ستون vector(N) برابر باشد
  EMBEDDING_PASSAGE_PREFIX / EMBEDDING_QUERY_PREFIX  برای مدل‌های E5: "passage: " و "query: "
"""
from __future__ import annotations

import hashlib
import hmac
import math
import os
import re
import threading
from typing import Literal

from fastapi import FastAPI, Header, HTTPException
from pydantic import BaseModel, Field

TOKEN = os.environ.get("EMBEDDER_TOKEN") or os.environ.get("KNOWLEDGE_EXTRACTOR_TOKEN", "")
BACKEND = os.environ.get("EMBEDDING_BACKEND", "sentence-transformers")
MODEL_NAME = os.environ.get("EMBEDDING_MODEL", "BAAI/bge-m3")
DIMENSIONS = int(os.environ.get("EMBEDDING_DIMENSIONS", "1024"))
MAX_TEXTS = int(os.environ.get("EMBEDDER_MAX_TEXTS", "64"))
MAX_CHARS = int(os.environ.get("EMBEDDER_MAX_CHARS", "8000"))
BATCH_SIZE = int(os.environ.get("EMBEDDER_BATCH_SIZE", "16"))
PASSAGE_PREFIX = os.environ.get("EMBEDDING_PASSAGE_PREFIX", "")
QUERY_PREFIX = os.environ.get("EMBEDDING_QUERY_PREFIX", "")

if not TOKEN and os.environ.get("ALLOW_NO_AUTH") != "1":
    raise RuntimeError("EMBEDDER_TOKEN (یا KNOWLEDGE_EXTRACTOR_TOKEN) تنظیم نشده است.")

app = FastAPI(title="knowledge-embedder", docs_url=None, redoc_url=None, openapi_url=None)

_lock = threading.Lock()
_model = None


class EmbedRequest(BaseModel):
    texts: list[str] = Field(min_length=1)
    kind: Literal["passage", "query"] = "passage"


def authorize(authorization: str | None) -> None:
    if not TOKEN:
        return
    supplied = (authorization or "").removeprefix("Bearer ").strip()
    if not hmac.compare_digest(supplied.encode(), TOKEN.encode()):
        raise HTTPException(401, "unauthorized")


def fake_vector(text: str) -> list[float]:
    """Embedding قطعی مبتنی بر هش واژه‌ها؛ فقط برای تست و توسعه."""
    vector = [0.0] * DIMENSIONS
    for word in re.findall(r"\w+", text.lower()):
        digest = hashlib.sha256(word.encode("utf-8")).digest()
        vector[int.from_bytes(digest[:4], "big") % DIMENSIONS] += 1.0
        vector[int.from_bytes(digest[4:8], "big") % DIMENSIONS] += 0.5
    norm = math.sqrt(sum(x * x for x in vector))
    if norm == 0:
        vector[0] = 1.0
        return vector
    return [x / norm for x in vector]


def load_model():
    global _model
    with _lock:
        if _model is None:
            from sentence_transformers import SentenceTransformer  # بارگذاری تنبل (سنگین)

            _model = SentenceTransformer(MODEL_NAME, device=os.environ.get("EMBEDDING_DEVICE", "cpu"))
    return _model


def encode(texts: list[str]) -> list[list[float]]:
    if BACKEND == "fake":
        return [fake_vector(t) for t in texts]
    model = load_model()
    vectors = model.encode(texts, normalize_embeddings=True, batch_size=BATCH_SIZE, convert_to_numpy=True)
    return [[float(x) for x in row] for row in vectors]


@app.get("/health")
def health() -> dict[str, object]:
    return {"status": "ok", "backend": BACKEND, "model": MODEL_NAME, "dimensions": DIMENSIONS}


@app.post("/embed")
def embed(body: EmbedRequest, authorization: str | None = Header(default=None)) -> dict[str, object]:
    authorize(authorization)

    if len(body.texts) > MAX_TEXTS:
        raise HTTPException(413, "too_many_texts")

    prefix = QUERY_PREFIX if body.kind == "query" else PASSAGE_PREFIX
    texts = [prefix + t[:MAX_CHARS] for t in body.texts]

    try:
        vectors = encode(texts)
    except Exception:
        # جزئیات خطا به کلاینت نشت نمی‌کند
        raise HTTPException(500, "embedding_failed")

    if any(len(v) != DIMENSIONS for v in vectors):
        raise HTTPException(500, "dimension_mismatch")

    return {"model": MODEL_NAME, "dimensions": DIMENSIONS, "embeddings": vectors}
