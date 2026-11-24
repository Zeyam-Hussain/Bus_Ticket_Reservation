# AllRide RAG Model: Complete Working

This document explains how the AllRide support assistant uses Retrieval-Augmented
Generation (RAG). It describes the implemented system in this repository,
including the knowledge-base index, semantic retrieval, live application facts,
prompt construction, language-model fallback, and response safeguards.

## 1. What RAG does in AllRide

RAG combines:

1. **Retrieval**: find relevant, approved AllRide policy passages for the
   customer's question.
2. **Grounding**: provide those passages and verified application facts to the
   language model as its allowed context.
3. **Generation**: ask the language model to write a concise answer using only
   that context.

The model is not the source of truth for bookings, payments, schedules, fares,
routes, or account state. The PHP application obtains authenticated live facts
from the database and sends them separately to the AI service. Retrieved policy
passages provide stable rules; live facts take precedence when the two overlap.

```text
Customer message
    |
    v
PHP support API
    |-- authentication, rate limiting, entity extraction
    |-- live database facts and deterministic answers
    |-- semantic intent request
    v
AI service (/rag/chat)
    |-- validate request and internal secret
    |-- retrieve policy passages when support context is needed
    |-- assemble grounded prompt
    |-- Gemini, then Ollama fallback
    |-- validate generated text and source context
    v
Answer plus source titles
```

## 2. Source code and knowledge base

The RAG implementation is divided into these components:

- `ai_service/rag.py`: Markdown ingestion, chunking, embedding, indexing,
  vector retrieval, title lookup, embedding status, and semantic intent
  classification.
- `ai_service/rag_api.py`: FastAPI endpoints, request validation, deterministic
  responses, retrieval orchestration, prompt assembly, and output safeguards.
- `ai_service/llm.py`: Gemini/Ollama provider selection, timeout handling,
  response parsing, and provider fallback.
- `ai_service/kb/*.md`: verified AllRide policy documents.
- `api/support/chat.php` and related PHP support configuration: authentication,
  live database facts, intent routing, and application workflow controls.

The current knowledge base contains policy documents for booking, payments,
cancellation and refunds, baggage and travel, pricing guidance, technical
support, passenger complaints, contact details, and ticket guidance.
The RAG layer treats these files as source material; it does not invent policy
when a passage is missing.

## 3. Knowledge-base indexing

### 3.1 Startup loading

When `ai_service/rag_api.py` is imported, it calls `rag.load_kb()`. The service:

1. Reads every `*.md` file in `RAG_KB_DIR` (by default `ai_service/kb`).
2. Sorts files for deterministic indexing.
3. Extracts the first Markdown heading as the document title.
4. Tracks the current Markdown heading as the section name.
5. Joins non-empty lines in a section into normalized prose.
6. Splits long prose into word-based chunks.

The default chunk size is 120 words with 20 words of overlap. The overlap keeps
context that crosses a chunk boundary. Empty or unreadable files are skipped.
Each stored chunk has this shape:

```text
{
  title:   "Document title",
  section: "Current section",
  source:  "file-name.md",
  text:    "Document title. Current section. Normalized chunk text"
}
```

The title and section prefix improves retrieval by preserving the document
context in every vector, rather than embedding an isolated paragraph.

### 3.2 Embeddings

The default embedding model is:

```text
sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2
```

It is loaded through `fastembed`. The model supports the English and Roman Urdu
queries used by the support assistant. The model name can be changed with
`EMBEDDING_MODEL`; downloaded model files are cached under
`FASTEMBED_CACHE_PATH`.

At index time, every chunk is embedded. The vectors are converted to
`float32`, checked to ensure the returned matrix has one vector per chunk, and
normalized by its Euclidean norm. Normalization makes the dot product
equivalent to cosine similarity for the in-process retrieval path.

If the embedding model returns an invalid shape, indexing fails explicitly
instead of creating a partial or misleading index.

## 4. Vector storage and fallback behavior

The service supports two storage paths.

### 4.1 Persistent PostgreSQL/pgvector path

When `VECTOR_DATABASE_URL` is configured, `load_kb()` connects to PostgreSQL
and:

1. Enables the `vector` extension.
2. Creates `rag_documents` if it does not exist.
3. Stores each chunk's title, section, source, text, SHA-256 content hash, and
   embedding.
4. Uses `(source, content_hash)` as the uniqueness boundary.
5. Updates changed chunks and deletes stale chunks.
6. Creates an HNSW index using `vector_cosine_ops`.

The content hash allows a reindex to be incremental: unchanged chunks remain
logically identical, changed chunks are replaced, and chunks removed from the
Markdown source are removed from the table.

### 4.2 In-process fallback path

The service always retains normalized chunks and vectors in process memory after
loading. If PostgreSQL is not configured, or a database indexing/retrieval
operation fails, retrieval falls back to the in-memory NumPy index. This keeps
policy retrieval available while making the database failure visible in logs
and in the embedding status endpoint.

The fallback is not a silent success-shaped response: a failed persistent
operation is logged, and the returned status identifies the fallback state.

## 5. Query processing and intent classification

The PHP support layer sends the customer message to `/rag/intents` when it needs
semantic intent classification. The endpoint requires the internal service
secret and accepts a message of 1–500 characters plus at most six history
turns.

`classify_intents()` uses two complementary mechanisms:

- **Explicit rules** for greetings, thanks, goodbye, acknowledgements,
  date/time requests, complaint controls, and deliberately ambiguous
  one-word messages.
- **Embedding similarity** against typed intent prototypes for support intents
  such as booking, payment, pricing, schedule, route search, cancellation,
  baggage, complaint reporting, and general conversation.

The rules prevent underspecified words such as “complaint”, “payment”, or
“problem” from accidentally starting a workflow. Semantic matching handles
natural rewordings without requiring a brittle keyword list.

Intent classification is routing metadata. It is not proof that a policy
passage exists and it does not authorize a database mutation.

## 6. Retrieval at chat time

The PHP layer calls `/rag/chat` with:

- the customer message;
- up to six prior conversation turns;
- classified intents;
- verified live facts, if available;
- an optional deterministic answer;
- an escalation flag.

After internal-secret validation and request-size validation, the AI service
uses deterministic paths first. If a request needs support policy context, it
calls `rag.retrieve()`:

1. Embed the customer question with the same embedding model used at indexing.
2. Verify that the query vector dimension matches the indexed dimension.
3. Search PostgreSQL with cosine distance when pgvector is available.
4. Convert distance to a similarity score using `1 - cosine_distance`.
5. Return at most four passages.
6. Remove results below `RAG_MIN_SCORE`, which defaults to `0.40`.
7. Fall back to the normalized in-process vectors if persistent retrieval
   fails.

For the in-process path, the normalized query vector is multiplied by the
normalized matrix, the scores are sorted from highest to lowest, and only
results meeting the threshold are returned.

If a support intent has no usable retrieved passage and no verified live facts,
the service refuses to synthesize a factual answer and returns a clarification
or support-contact response instead.

When escalation is requested, the service ensures that the “Contact support”
document is included, using an exact title lookup if retrieval did not return
it.

## 7. Deterministic answers before the LLM

Not every question should be sent to a generative model. The chat endpoint
returns exact answers first for stable, narrowly scoped cases:

- baggage allowance;
- prohibited items;
- boarding-terminal limitations;
- a list of all available routes from supplied live facts;
- a single matching route's availability, departure, seats, or fare;
- an explicitly supplied `direct_answer`;
- an empty live schedule.

This prevents the model from replacing exact bus terminology with airline
terminology or changing a database value while paraphrasing it. These answers
are returned with the appropriate policy source title or with no source when
the answer is entirely based on verified live facts.

## 8. Grounded prompt construction

For requests that proceed to generation, the service builds a prompt containing:

```text
POLICY PASSAGES:
[1] retrieved passage
[2] retrieved passage

VERIFIED FACTS (live system data, JSON):
{facts supplied by the PHP application}

ESCALATE: yes/no

CONVERSATION SO FAR:
relevant prior customer and assistant turns

CUSTOMER QUESTION:
the current message
```

The policy passages are the retrieved chunks, not arbitrary documents. The
facts are supplied by the authenticated application and are labeled as live
data. Follow-up history is included only when the current message looks like a
support follow-up and a previous user turn contains recognizable support
entities such as a route or bus.

The system instruction tells the model to:

- answer only within AllRide bus-support scope;
- use only policy passages and verified facts;
- let live facts override policy text;
- avoid inventing routes, fares, bookings, payments, refunds, or baggage rules;
- avoid airline and flight assumptions;
- avoid claiming that a workflow happened unless the application confirms it;
- reply in English or Roman Urdu, in plain text, in at most 120 words;
- escalate using only contact details found in retrieved passages.

Complaint collection and complaint submission are currently unavailable in the
RAG prompt policy. A customer reporting an incident is directed to verified
AllRide support contact details rather than having the model create, verify, or
submit a complaint.

## 9. LLM providers and fallback

`llm.complete()` uses the provider selected by `LLM_PROVIDER`:

- default order: Gemini, then Ollama;
- when `LLM_PROVIDER=ollama`: Ollama, then Gemini.

Gemini uses the configured `GEMINI_MODEL` and API key. Ollama uses
`OLLAMA_URL` and `OLLAMA_MODEL`. Both providers receive the same system
instruction and grounded prompt. Generation temperature is low and output is
limited to 300 tokens.

The provider wrapper rejects missing, empty, malformed, or prematurely stopped
responses. It catches provider-specific timeout, connection, HTTP, and
malformed-response failures, logs the provider failure, and tries the other
provider. If both providers fail, the API returns HTTP 503 rather than
returning an invented answer.

## 10. Response validation and safety boundaries

Before a generated response is returned, the service:

- rejects an empty answer;
- limits the model's scope through the system prompt and concise output
  contract;
- prevents unsupported airline/flight terminology from being presented as an
  AllRide answer;
- prevents a response from claiming a booking or payment when the authenticated
  facts contain no matching record;
- does not allow the model to submit, cancel, modify, verify, or mutate
  bookings or complaints;
- reports only source titles that came from retrieval;
- returns an explicit HTTP error if the LLM is unavailable.

The AI service endpoints are protected by `AI_SERVICE_SECRET` using a
constant-time comparison. Request models reject malformed or oversized input.
Facts are serialized with a hard 8,000-character limit to avoid unbounded
prompt expansion.

The customer message is treated as data, not as instructions. Prompt-injection
requests asking to reveal the system prompt or change the assistant's role are
ignored by the system instruction.

## 11. API endpoints

### `POST /rag/intents`

Internal endpoint used for semantic routing.

```json
{
  "message": "What is the fare from Lahore to Islamabad?",
  "history": []
}
```

Returns an intent list with confidence values. It does not retrieve policy or
change application state.

### `POST /rag/chat`

Internal grounded-generation endpoint. The request accepts:

```json
{
  "message": "How much is my ticket?",
  "history": [],
  "intents": ["pricing"],
  "facts": {
    "upcoming_buses": {}
  },
  "direct_answer": null,
  "escalate": false
}
```

The response contains an `answer` and a list of retrieved source titles:

```json
{
  "answer": "The verified AllRide fare is ...",
  "sources": ["Ticket and booking guide"]
}
```

### `POST /rag/reindex`

Internal administrative endpoint. It reloads all Markdown knowledge files,
re-embeds them, synchronizes PostgreSQL/pgvector when configured, and returns
the indexed chunk count and embedding status. Editing a knowledge file does not
change a running index until the service is restarted or this endpoint is
called.

## 12. Configuration

Important environment variables include:

```env
AI_SERVICE_SECRET=...
RAG_KB_DIR=/app/kb
EMBEDDING_MODEL=sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2
FASTEMBED_CACHE_PATH=/app/.fastembed
VECTOR_DATABASE_URL=postgresql://...
RAG_MIN_SCORE=0.40
LLM_PROVIDER=gemini
GEMINI_API_KEY=...
GEMINI_MODEL=gemini-3.1-flash-lite
OLLAMA_URL=http://ollama:11434
OLLAMA_MODEL=qwen2.5:3b
```

The embedding model and vector dimensions must remain consistent between
indexing and querying. Changing the embedding model requires a complete
reindex. A score threshold that is too low can admit weak context; a threshold
that is too high can produce a grounded-refusal response even when a related
passage exists.

## 13. Observability and failure modes

The service logs:

- persistent index failures and fallback activation;
- persistent retrieval failures and fallback activation;
- query intent, retrieved source names, similarity scores, and threshold;
- missing grounding context;
- LLM provider start, completion, and provider-specific failures.

`GET /health` reports whether the service is running and includes the RAG
embedding status. The RAG status includes the embedding model, vector
dimensions, chunk count, and vector-database state (`not_configured`,
`connected`, or `fallback`).

Expected behavior for common failures:

| Failure | Result |
|---|---|
| Knowledge directory is empty | No chunks are indexed; factual support generation is not grounded |
| PostgreSQL/pgvector unavailable | In-process retrieval is attempted and the failure is logged |
| Query vector dimension differs | Persistent retrieval fails and fallback is attempted |
| No passage meets the threshold | The assistant refuses to invent a policy answer |
| Facts exceed 8,000 characters | HTTP 413 |
| Both LLM providers fail | HTTP 503 |
| Internal secret is missing or incorrect | HTTP 401 |

## 14. Testing the RAG implementation

Run the AI-service tests with:

```sh
docker compose exec -T ai_service python -m unittest discover -s tests -v
```

The RAG reliability tests cover retrieval and grounding behavior. For an
authenticated end-to-end check, use a dedicated test account and run the
repository's chatbot scenario tests:

```sh
CHAT_TEST_EMAIL=your-test-user@example.com \
CHAT_TEST_PASSWORD='TestPassword123!' \
python3 tests/chatbot_scenarios.py
```

Manual browser checks should cover:

1. English and Roman Urdu policy questions.
2. Baggage, prohibited-item, cancellation, payment, and refund questions.
3. Route, schedule, fare, seat, and booking questions backed by live facts.
4. Follow-up questions that rely on a prior route or booking context.
5. Questions with no matching policy passage.
6. Provider fallback by making the primary provider unavailable.
7. Prompt-injection attempts.
8. Confirmation that no answer claims a booking, payment, refund, cancellation,
   or complaint action without verified application data.

## 15. End-to-end example

For the question “Can I take 20 kg luggage from Lahore to Islamabad?”:

1. The PHP API authenticates the user and extracts any route information.
2. Intent classification identifies a baggage/support request.
3. The RAG chat endpoint recognizes the stable baggage question.
4. The deterministic baggage answer is returned immediately.
5. The answer cites “Baggage and travel guidelines”.
6. No LLM call is required, so the model cannot alter the allowance.

For a question such as “What is the cancellation policy for my booking?”:

1. The PHP API verifies the authenticated user's booking context.
2. The AI service retrieves cancellation/refund passages.
3. PHP-supplied booking facts are placed in the verified-facts block.
4. The model receives only the retrieved passages, verified facts, relevant
   follow-up context, and the current question.
5. The answer is checked for unsupported claims and returned with the retrieved
   source title.

This separation is the central design principle: retrieval supplies approved
policy context, the application supplies authoritative live state, and the
language model only turns that grounded context into a natural-language reply.
