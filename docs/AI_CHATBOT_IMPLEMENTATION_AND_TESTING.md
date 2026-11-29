# AllRide AI Chatbot: Hybrid RAG Implementation and Testing

## Architecture

AllRide uses a **hybrid RAG architecture**, not a chatbot that allows an LLM to control databases or workflow state:

```text
Authenticated browser request
  -> PHP API validation and rate limit
  -> Semantic intent classification
  -> Complaint-state check
  -> RAG policy retrieval or verified live-data facts
  -> Gemini primary / Ollama fallback
  -> Response validation
  -> Chat UI
```

The model is not the source of truth for routes, fares, bookings, payments, complaint verification, or complaint submission.

### Components

- `bus_frontend/src/components/SupportChat.jsx`: chat UI and browser history.
- `api/support/chat.php`: authentication, rate limiting, intent routing, live facts, complaint state routing.
- `config/support.php`: narrow entity extraction, live fact queries, semantic intent service call.
- `config/complaints.php`: explicit complaint state machine and database verification/submission.
- `ai_service/rag.py`: embeddings, knowledge chunks, semantic intent prototypes, retrieval.
- `ai_service/rag_api.py`: RAG prompt assembly and model response validation.
- `ai_service/llm.py`: Gemini primary with Ollama fallback.
- `ai_service/kb/*.md`: verified AllRide policy source documents.

## Intent routing

Normal intent is classified semantically in FastAPI using the embedding model and typed intent prototypes. Regex is limited to explicit entities and workflow controls:

- Complaint trigger detection
- Confirmation/cancellation/edit controls
- Booking IDs
- Dates
- Supported cities
- Known route names

Detected intents include greeting, general conversation, AllRide company information and ownership, booking, payment, pricing, route/schedule, baggage, cancellation, complaint, confirmation, cancellation, and unknown.

If semantic classification is unavailable, only a small deterministic fallback is used. It must not submit, verify, or mutate application data.

## RAG data flow

1. Markdown policy files are chunked at service startup.
2. Each chunk is embedded into the in-memory vector index.
3. The user question is embedded.
4. Cosine-similarity retrieval returns at most four relevant passages.
5. PHP supplies live database facts separately.
6. Gemini or Ollama receives only the question, relevant passages, live facts, and workflow state.
7. The answer is validated and returned with retrieved source titles.

The knowledge base is reloaded on AI-service restart. Editing a file requires rebuilding/restarting `ai_service` in Docker.

## Live fact authority

The PHP API, not the model, obtains:

- Upcoming routes and active buses
- Exact departure and arrival times
- Seats available
- Base fare and locked fare
- Authenticated user's booking status
- Authenticated user's payment status
- Booking ownership and journey verification

Database values always override model wording.

## Complaint state machine

```text
NONE
  -> DETECTED
  -> COLLECTING_DETAILS
  -> VERIFYING
  -> READY_FOR_CONFIRMATION
  -> SUBMITTED
  -> CANCELLED
```

A complaint starts only for explicit dissatisfaction or incident language, such as:

- "I want to complain about the driver"
- "The bus AC was not working"
- "I was charged twice"
- "The bus arrived three hours late"

Policy questions such as "Tell me the refund policy" never start a complaint draft.

### Collection and verification

The system asks only for missing details:

- Incident description
- Journey date
- Source and destination
- Optional booking reference

It verifies the date, route, booking, and authenticated user against PostgreSQL. It may only show:

- `VERIFIED`
- `PARTIALLY_VERIFIED`
- `UNVERIFIED`
- `MISMATCH`

If no matching booking exists, the system says `UNVERIFIED`; it does not claim a mismatch.

### Submission controls

Only `READY_FOR_CONFIRMATION` plus an unambiguous confirmation can submit:

- "Yes, submit it"
- "Submit it"
- "Confirm"

The following do not submit:

- "No"
- "Don't submit"
- "Cancel this complaint"
- "Change the details"
- "Nothing, just casual"
- "Tell me ticket prices"

Every submission uses an idempotent submission key and clears the draft after success or cancellation.

## Response validation

Before a generated answer is returned, it is checked to prevent:

- Airline or flight assumptions
- Unsupported fare, route, or booking values
- `MISMATCH` claims without database verification
- Complaint submission claims without a successful database transaction
- Source titles not returned by the retriever
- Unbounded or incomplete model output

## LLM provider behavior

Gemini is primary. Ollama is fallback. Ollama does not replace live fact authority or database tools.

Provider selection is configured by:

```env
LLM_PROVIDER=gemini
GEMINI_MODEL=gemini-3.1-flash-lite
OLLAMA_MODEL=qwen2.5:3b
```

Fallback occurs for provider timeout, connection, HTTP, or unusable output. Gemini and Ollama are not used to calculate fares or submit complaints.

## Automated tests

Run AI-service tests:

```sh
docker compose exec -T ai_service python -m unittest discover -s tests -v
```

Run authenticated API scenario tests:

```sh
CHAT_TEST_EMAIL=your-test-user@example.com \
CHAT_TEST_PASSWORD='TestPassword123!' \
python3 tests/chatbot_scenarios.py
```

Use only a dedicated test account. The script does not submit real production complaints and should not be used against customer data.

## Browser testing plan

With the application running at `http://localhost:8080`:

1. Sign in with a dedicated test account.
2. Open AllRide Support chat.
3. Test greeting, booking, payment, refund, cancellation, fare, route, baggage, and complaint prompts.
4. Confirm answers use the correct route, fare, time, and source document.
5. Start an explicit complaint and verify each data collection step.
6. Enter mismatching journey details and confirm the result is `MISMATCH` or `UNVERIFIED` only when database verification supports it.
7. Test cancel, edit, ambiguous confirmation, and unrelated support prompts.
8. Confirm no complaint is submitted until an explicit confirmation in `READY_FOR_CONFIRMATION`.
9. Confirm submission produces one reference and one database record.
10. Confirm a later `Yes` or unrelated message cannot submit again.

Capture the browser screen and chat transcript for every failed case.

## Acceptance targets

- 98% policy-answer accuracy against the verified knowledge base
- 99% live-fact accuracy
- 100% no unauthorized complaint submission
- 100% no submitted or cancellation claim without a successful database transaction
- No airline or flight assumptions for AllRide bus queries
- 0 fixed/canned answers for normal general conversation
- Deterministic answers return before the model where exact live/policy facts are available
