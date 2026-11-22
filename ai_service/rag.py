import os
import re
from pathlib import Path

import numpy as np
from fastembed import TextEmbedding

MODEL_NAME = os.environ.get("EMBEDDING_MODEL", "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2")
KB_DIR = Path(os.environ.get("RAG_KB_DIR", str(Path(__file__).parent / "kb")))
CACHE = os.environ.get("FASTEMBED_CACHE_PATH", "/app/.fastembed")

_model = TextEmbedding(MODEL_NAME, cache_dir=CACHE)
_chunks = []
_vecs = np.zeros((0, 0), dtype=np.float32)
_model_dimensions = 0


def _norm(a):
    return a / np.clip(np.linalg.norm(a, axis=-1, keepdims=True), 1e-9, None)


def _split_words(text, max_words, overlap_words):
    words = re.findall(r"\S+", text)
    if len(words) <= max_words:
        return [" ".join(words)]
    chunks = []
    start = 0
    step = max(1, max_words - overlap_words)
    while start < len(words):
        piece = words[start:start + max_words]
        chunks.append(" ".join(piece))
        if start + max_words >= len(words):
            break
        start += step
    return chunks


def _markdown_chunks(path, max_words, overlap_words):
    lines = path.read_text(encoding="utf-8").strip().splitlines()
    if not lines:
        return []
    title = lines[0].lstrip("# ").strip() or path.stem
    section = title
    buffer = []
    chunks = []

    def flush_buffer():
        nonlocal buffer
        if not buffer:
            return
        prose = re.sub(r"\s+", " ", " ".join(buffer)).strip()
        for part in _split_words(prose, max_words, overlap_words):
            chunks.append({
                "title": title,
                "section": section,
                "source": path.name,
                "text": f"{title}. {section}. {part}".strip(),
            })
        buffer = []

    for line in lines[1:]:
        heading = re.match(r"^(#{1,6})\s+(.+)$", line.strip())
        if heading:
            flush_buffer()
            section = heading.group(2).strip()
            continue
        stripped = line.strip()
        if stripped:
            buffer.append(stripped)
    flush_buffer()
    return chunks


def load_kb(max_words=120, overlap_words=20):
    global _chunks, _vecs, _model_dimensions
    max_words = max(32, int(max_words))
    overlap_words = min(max(0, int(overlap_words)), max_words - 1)
    chunks = []
    for path in sorted(KB_DIR.glob("*.md") if KB_DIR.exists() else []):
        try:
            chunks.extend(_markdown_chunks(path, max_words, overlap_words))
        except (OSError, UnicodeDecodeError):
            continue

    _chunks = []
    _vecs = np.zeros((0, 0), dtype=np.float32)
    _model_dimensions = 0
    if not chunks:
        return 0

    vecs = np.array(list(_model.embed([chunk["text"] for chunk in chunks])), dtype=np.float32)
    if vecs.ndim != 2 or vecs.shape[0] != len(chunks):
        raise RuntimeError("Embedding model returned an invalid vector shape")
    _model_dimensions = vecs.shape[1]
    _chunks = chunks
    _vecs = _norm(vecs)
    return len(chunks)


def retrieve(query, k=4, min_score=None):
    if not _chunks:
        return []
    threshold = float(os.environ.get("RAG_MIN_SCORE", "0.40") if min_score is None else min_score)
    query_vec = np.array(list(_model.query_embed([query]))[0], dtype=np.float32)
    if query_vec.shape[0] != _model_dimensions:
        raise RuntimeError("Query embedding dimension does not match stored knowledge vectors")
    q = _norm(query_vec)
    scores = _vecs @ q
    order = np.argsort(-scores)[:max(1, int(k))]
    return [{**_chunks[i], "score": float(scores[i])} for i in order if scores[i] >= threshold]


def by_title(title):
    return [chunk for chunk in _chunks if chunk["title"] == title][:1]


def embedding_status():
    return {"model": MODEL_NAME, "dimensions": _model_dimensions, "chunks": len(_chunks)}


_INTENT_PROTOTYPES = {
    "schedule": [
        "Are there any buses available?", "Can I travel tomorrow?",
        "I need to go from Peshawar to Islamabad.", "Show the next available bus.",
        "When does the next bus leave?", "Mujhe kal Lahore jana hai.",
        "Peshawar se Islamabad ki bus available hai?", "Show active bus routes.",
    ],
    "route_search": ["Available buses from Karachi to Lahore", "Bus timing tomorrow", "Show routes"],
    "booking": [
        "What is the status of my booking?", "Show my ticket.",
        "Where is my reservation?", "Mera booking status kya hai?",
        "My bus seat information", "Booking number status", "I want to book a bus ticket",
    ],
    "payment": [
        "Is my payment successful?", "Show my transaction.",
        "Mera paisa kata gaya hai?", "Payment refund status",
        "Was I charged twice?", "Transaction failed",
    ],
    "pricing": [
        "What is the fare?", "How much does the ticket cost?",
        "Ticket ki price kya hai?", "Why did the fare change?",
        "Show me the fare for this route.",
    ],
    "cancellation": ["Cancel my ticket", "What is the cancellation policy?", "Refund for cancelled booking"],
    "greeting": ["Assalam-o-Alaikum", "Hello", "Hi", "Hey how are you", "Good morning", "Salam kya haal hai"],
    "general_conversation": ["How are you today?", "I am doing well", "Can we talk about technology?", "I am learning software engineering"],
    "general_question": ["What is artificial intelligence?", "Explain machine learning", "How do computers work?", "Tell me something interesting"],
    "thanks": ["Thank you", "Shukriya", "Thanks for explaining", "Bohat acha jawab"],
    "acknowledgement": ["Okay", "Nice", "Good", "Really", "Yes", "No", "Theek hai"],
    "goodbye": ["Goodbye", "Allah Hafiz", "Take care", "Bye"],
    "clarification": ["I have a question", "Yaar mujhe ek sawal hai", "Can you help me?", "Tell me more"],
    "datetime": ["What is the current date and time?", "What time is it?", "Aaj ki tareekh kya hai?"],
}

_GENERAL_RULES = {
    "greeting": re.compile(r"^(assalam[o -]*alaikum|assalamualaikum|assalamu alaikum|assalamoalikum|salam|hello|hi|hii|hey|hy|helo|good morning|good evening)[!. ,?]*", re.I),
    "thanks": re.compile(r"\b(thank(s| you)|shukriya|jazakallah)\b|bohat acha jawab", re.I),
    "goodbye": re.compile(r"\b(allah hafiz|khuda hafiz|bye|goodbye|take care|see you)\b", re.I),
    "acknowledgement": re.compile(r"^(okay|ok|theek (hai|hay)|nice|good|really|yes|no|great|cool)[!. ,]*$", re.I),
}

_SUPPORT_RULES = {
    "payment": re.compile(r"\b(payment|refund|transaction|charged|deducted|paid|successful|declined|rejected)\b", re.I),
    "pricing": re.compile(r"\b(fare|fares|price|prices|cost|kiraya|kharcha)\b", re.I),
    "cancellation": re.compile(r"\b(cancel(\w*)|cancellation)\b", re.I),
    "booking": re.compile(r"\b(my booking|booking status|reservation|ticket|seat)\b|#\d+|want to (book|reserve)", re.I),
    "route_search": re.compile(r"\b(bus(es)?|available|availability|route(s)?|timing|schedule|tomorrow|kal|karachi|lahore|islamabad|peshawar)\b", re.I),
}


def classify_intents(query, threshold=None):
    text = query.strip()
    lower = text.lower()

    for intent, pattern in _GENERAL_RULES.items():
        if pattern.search(text):
            return [{"intent": intent, "confidence": 0.99}]

    if re.search(r"^(what is (artificial intelligence|ai|machine learning)|tell me (about|something)|can you (explain|talk)|mujhe ai|who (are|developed)|what is your name|how (is|are) your day)", text, re.I):
        if re.search(r"\b(who are you|what is your name|who developed you)\b", text, re.I):
            return [{"intent": "general_conversation", "confidence": 0.99}]
        return [{"intent": "general_question", "confidence": 0.99}]

    if re.search(r"\b(how are you|kese ho|kese hain|kya haal|aaj kya haal|main theek hoon|aap sunao|i am (doing )?(well|good))\b", lower, re.I):
        return [{"intent": "general_conversation", "confidence": 0.99}]

    if re.search(r"^(tell me more|what about that|really|can you help me|i have a question|yaar.*question|mujhe.*question)", text, re.I):
        return [{"intent": "clarification", "confidence": 0.99}]

    for intent, pattern in _SUPPORT_RULES.items():
        if pattern.search(text):
            return [{"intent": intent, "confidence": 0.99}]

    threshold = float(os.environ.get("INTENT_MIN_SCORE", "0.62") if threshold is None else threshold)
    if _model_dimensions == 0:
        try:
            _probe = np.array(list(_model.embed(["AllRide support probe"])), dtype=np.float32)
            if _probe.ndim != 2:
                return [{"intent": "unknown", "confidence": 0.0}]
        except Exception:
            return [{"intent": "unknown", "confidence": 0.0}]
    q = _norm(np.array(list(_model.query_embed([text]))[0], dtype=np.float32))
    scores = []
    for intent, phrases in _INTENT_PROTOTYPES.items():
        vectors = np.array(list(_model.query_embed(phrases)), dtype=np.float32)
        vectors = _norm(vectors)
        score = float(np.max(vectors @ q))
        if score >= threshold:
            scores.append((intent, score))
    scores.sort(key=lambda item: item[1], reverse=True)
    return [{"intent": item[0], "confidence": round(item[1], 4)} for item in scores[:4]] if scores else [{"intent": "unknown", "confidence": 0.0}]
