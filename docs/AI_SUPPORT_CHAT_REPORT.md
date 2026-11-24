# AllRide Support Chat: Implementation and User Request Flow

> Current architecture: hybrid RAG plus semantic intent routing, live database facts, explicit complaint state, Gemini primary, and Ollama fallback. A complete implementation and testing guide is in [AI_CHATBOT_IMPLEMENTATION_AND_TESTING.md](AI_CHATBOT_IMPLEMENTATION_AND_TESTING.md).

## 1. Overview

The support chat combines three different components:

1. **PHP application API** authenticates the passenger, identifies a small set of
   intents, reads any relevant live facts from PostgreSQL, and calls the AI
   service.
2. **Retrieval-augmented generation (RAG)** finds relevant passages in the
   project's support knowledge base and places them in the language model's
   prompt.
3. **A language model (LLM)** writes a natural-language answer using the policy
   passages, live facts, conversation history, and support instructions.

The LLM does not connect to PostgreSQL and does not execute SQL. PHP performs
the application queries and sends their results to the AI service as verified
facts.

```text
Passenger in browser
  -> SupportChat widget
  -> POST /api/support/chat.php (JWT-authenticated)
  -> PHP intent matching and parameterized PostgreSQL queries
  -> POST /rag/chat (shared internal secret)
  -> embedding retrieval from ai_service/kb/*.md
  -> Gemini language model, with Ollama fallback
  <- answer and source titles
  <- widget displays answer, sources, or an error/retry control
```

## 2. Components and files

| Component | Location | Responsibility |
|---|---|---|
| Browser chat widget | `bus_frontend/src/components/SupportChat.jsx` | Chat UI, local conversation history, login prompt, request and retry behavior |
| Home-page mount | `bus_frontend/src/components/Index.jsx` | Renders the widget on the home page |
| Customer-facing API | `api/support/chat.php` | Requires a valid user JWT, validates input, rate-limits successful requests, gathers live facts, calls AI |
| Intent matching and SQL facts | `config/support.php` | Detects booking/payment/schedule/pricing keywords and retrieves user-scoped facts |
| Support-chat database migration | `migrations/002_support_chat.sql` | Adds a rate-limit and escalation log, without storing conversation text |
| Fresh-install schema | `database/schema.sql` | Creates the same support log table for new databases |
| RAG retrieval | `ai_service/rag.py` | Chunks markdown, embeds it, and retrieves the closest passages |
| AI endpoint and prompt | `ai_service/rag_api.py` | Validates internal requests, retrieves passages, assembles prompt, calls LLM |
| LLM provider client | `ai_service/llm.py` | Calls Gemini first, then Ollama on failure |
| Policies and FAQ source | `ai_service/kb/*.md` | Human-edited source material used by retrieval |
| AI service application | `ai_service/main.py` | Registers the RAG endpoint alongside the existing pricing endpoints |
| Service topology | `docker-compose.yml` | Runs the PHP app, PostgreSQL, AI service, and Ollama |

## 3. What RAG means here

RAG means **retrieval-augmented generation**:

- **Retrieval** searches existing support text for passages relevant to the
  current question.
- **Augmentation** adds those passages and any live application facts to the
  LLM's prompt.
- **Generation** asks the LLM to write a concise answer from that supplied
  context.

This implementation does not use a remote vector database. At AI service
startup, `ai_service/rag.py` reads the markdown files in `ai_service/kb/`,
breaks paragraphs into chunks of roughly 120 words, and adds each article's
title to its chunks. `fastembed` creates a 384-dimensional embedding for each
chunk using `sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2`. The normalized vectors are held in the
AI service's memory.

For each question, it embeds the retrieval query, calculates cosine similarity
against the in-memory vectors, and returns at most four matches whose score is
at least `RAG_MIN_SCORE` (default `0.40`). The assistant response includes the
titles of retrieved articles as `sources`.

The model files are cached at the path specified by
`FASTEMBED_CACHE_PATH` (the container default is `/app/.fastembed`). The
knowledge-base contents themselves are loaded and embedded when the AI service
starts. Editing an article therefore requires rebuilding/restarting the AI
service for the running service to use the update.

## 4. End-to-end request lifecycle

### 4.1 Opening and using the widget

The floating widget is mounted on the home page. It reads the app's
`access_token` from browser local storage. If there is no token, it shows a
login prompt. For an authenticated user, it sends a JSON POST to
`/api/support/chat.php` with:

- `message`: the current question (up to 500 characters)
- `history`: up to the last six non-error user/assistant turns

The widget sends the JWT in the `Authorization: Bearer ...` header. The
conversation is kept in browser component state; there is no chat-transcript
table and the PHP endpoint does not log the question or answer.

### 4.2 PHP authentication and input handling

The PHP endpoint loads the shared core, database, token validation, pricing,
and support helpers. `validate_token.php` verifies the JWT before the chat code
continues. The endpoint accepts POST only and validates that a message is
present and no longer than 500 characters. It limits submitted history to six
turns and 800 characters per turn.

The authenticated user's ID comes from the verified JWT. SQL queries use that
ID when looking up their bookings and payments; a customer cannot obtain
another user's booking data by supplying someone else's booking number.

### 4.3 Intent detection and live facts

PHP uses keyword/regular-expression rules, not an LLM classifier, to detect
these four live-data intents:

- `booking`
- `payment`
- `schedule`
- `pricing`

When an intent matches, PHP runs fixed, parameterized SQL queries and sends
the returned values as `facts`. The LLM only receives the resulting JSON; it
does not receive database credentials or SQL access.

Examples of live information provided to the LLM include:

- the passenger's latest bookings, statuses, route, departure, seat, and fare
- the passenger's latest payment statuses, amounts, methods, and timestamps
- upcoming buses, times, bus types, available-seat counts, and applicable fare
- pricing demand factors and the passenger's current locked fare, if available

The schedule search can match the four configured cities and dates expressed
as `YYYY-MM-DD`, today, or tomorrow (including the configured Roman Urdu date
words). Without a date, it searches the next seven days. Route/time extraction
is intentionally simple and based on those rules.

### 4.4 Rate limit and event logging

Before calling the AI, PHP counts support-chat log entries for the authenticated
user in the preceding minute. Ten logged successful responses are allowed per
minute; further attempts receive HTTP 429. After a successful AI response,
PHP logs the user ID, detected intents (or `policy`), escalation flag, and
timestamp in `support_chat_log`.

Failed requests are not inserted into this log. Thus the current limit is
based on successful responses, not every attempted message.

### 4.5 PHP-to-AI service request

PHP posts the message, bounded conversation history, detected intents, live
facts, and escalation flag to the internal AI endpoint at
`AI_SERVICE_URL/rag/chat`. It supplies `AI_SERVICE_SECRET` in the
`X-Internal-Secret` header. The AI service rejects a missing or incorrect
secret.

The AI endpoint limits the message to 500 characters, history to six entries
of up to 800 characters each, and facts to 8,000 serialized characters.
Requests with oversized facts receive HTTP 413.

### 4.6 Context selection and prompt assembly

The RAG service retrieves up to four relevant knowledge-base chunks. If PHP
marks the question for escalation, the service also includes the
`Contact support` passage if it was not already retrieved.

For a short follow-up question of fewer than five words, the service prefixes
the most recent user question from history to the RAG retrieval query. The
actual latest question is still passed as the customer's question in the final
prompt.

The prompt combines:

1. retrieved **POLICY PASSAGES**
2. PHP-supplied **VERIFIED FACTS**
3. the **ESCALATE** yes/no flag
4. the bounded **CONVERSATION SO FAR**
5. the **CUSTOMER QUESTION**

The system instructions tell the LLM to stay within AllRide support topics,
prefer live facts over policy passages for account-specific details, avoid
guessing when context is missing, avoid changing or promising booking/refund
outcomes, and answer in English or Roman Urdu in plain text, ideally within
120 words. These are prompt instructions, not a formal guarantee that an LLM
can never produce an incorrect answer; important policy details should be
checked and the prompt should not replace normal application authorization.

### 4.7 LLM response and UI

By default, `ai_service/llm.py` attempts Google Gemini with a bounded timeout
using `GEMINI_API_KEY` and `GEMINI_MODEL`. If Gemini is unavailable or returns
an unusable response, it attempts Ollama once at `OLLAMA_URL` using
`OLLAMA_MODEL` (default `qwen2.5:3b`). If both providers fail, the API returns
a controlled service-unavailable response. The response includes answer text
and the titles of the passages retrieved.

The PHP endpoint returns the answer, source titles, detected intents, and
escalation flag to the widget. The widget shows the answer and source labels.
On an HTTP/API failure it displays an error bubble and Retry button. It does
not stream partial tokens.

## 5. Supported question categories

There are **five broad user-facing categories**, with four categories that
trigger live SQL intents and one general RAG category. Escalation is an
additional handling path rather than a separate knowledge category.

| Category | How it is answered | Examples |
|---|---|---|
| Policy and general FAQ | RAG retrieves support articles; no account facts are required | How to book; ticket and booking statuses; cancellation/refund policy; accepted payment methods; payment troubleshooting; baggage and travel guidance; terminal availability; contact support |
| Personal booking | `booking` intent queries the authenticated user's bookings | “What is my booking status?” or “Show booking #123” |
| Personal payment | `payment` intent queries the authenticated user's payments and related bookings | “Is my payment successful?” or “Was my payment declined?” |
| Bus schedule and availability | `schedule` intent searches upcoming routes and includes schedule facts | “What buses are available tomorrow?” or a supported city pair and date |
| Fare and dynamic pricing | `pricing` intent includes available fare and demand factors, with a matching pricing article | “Why did my fare change?” or “What is the fare from Lahore to Karachi?” |

The knowledge base currently contains seven markdown articles:

1. `booking_guide.md`
2. `ticket_guide.md`
3. `cancellation_refund.md`
4. `payments.md`
5. `baggage_travel.md`
6. `dynamic_pricing.md`
7. `contact.md`

The exact answerable detail is limited to the facts in those articles and the
live fields retrieved from the existing database. The example cancellation
percentages, baggage limits, contact details, and other policy statements in
the knowledge base are sample values. Replace them with approved real
AllRide policies before treating them as authoritative.

## 6. Escalation behavior

PHP sets the escalation flag when the message contains configured phrases
related to deducted/duplicate payments, accidents, harassment, unsafe
conditions, stolen items, or lost property. The AI endpoint adds the contact
article when escalation is set and instructs the model to direct the user to
a human agent.

This is phrase matching, not a comprehensive safety classifier. A differently
worded urgent report may not trigger escalation. The chat can explain how to
contact support, but it does not create a support ticket or connect a live
agent.

## 7. Data, privacy, and security boundaries

- The customer endpoint requires a valid application JWT.
- Booking and payment data is scoped to the logged-in user in SQL.
- SQL statements use prepared parameters for variable values.
- The AI service is internal to the Compose network and uses a shared secret
  for its RAG endpoint.
- The database stores a limited event log: user ID, intent labels, escalation
  flag, and time. It does not store message or answer text.
- Conversation history is sent by the browser to the PHP endpoint and onward
  to the configured LLM provider as prompt context.
- Gemini requests are external and contain the verified prompt/facts PHP adds;
  they do not include API credentials in customer-visible responses. Ollama is
  used locally as the fallback. Keep secrets in the environment and do not put
  credentials into the chat.
- The LLM is not the authorization boundary. PHP's verified user ID and
  database filters are what constrain private account lookups.

## 8. Runtime configuration and deployment

The relevant variables are shown with placeholders in `.env.example`:

| Variable | Purpose |
|---|---|
| `AI_SERVICE_SECRET` | Shared secret for PHP-to-AI internal calls |
| `AI_SERVICE_URL` | PHP's internal AI service URL (Compose default: `http://ai_service:8000`) |
| `LLM_PROVIDER` | Provider preference (`gemini` default; Ollama remains the fallback) |
| `GEMINI_API_KEY` | Google Gemini API key |
| `GEMINI_MODEL` | Gemini model (default: `gemini-3.8-flash`) |
| `GEMINI_TIMEOUT_SECONDS` | Gemini request timeout (default: 30) |
| `OLLAMA_MODEL` | Local Ollama model (default: `qwen2.5:3b`) |
| `OLLAMA_TIMEOUT_SECONDS` | Ollama request timeout (default: 90) |
| `OLLAMA_URL` | Internal Ollama endpoint; Compose sets `http://ollama:11434` |
| `FASTEMBED_CACHE_PATH` | Embedding model cache location |
| `RAG_MIN_SCORE` | Retrieval similarity threshold; default `0.40` |

The Python dependencies for RAG and HTTP calls are pinned in
`ai_service/requirements.txt`. The AI image downloads the embedding model
during build. Ollama model files persist in the `ollama_data` Docker volume.

For an existing database, apply `migrations/002_support_chat.sql` once. The
fresh-install schema already defines the log table. After setting environment
variables, build and start the services, then pull the configured Ollama model
into the Ollama service. Changing `.env.example` alone does not configure a
running deployment; update the deployment's actual environment file and
recreate/restart services as required.

## 9. Errors and troubleshooting

| Symptom | Likely cause | Where to check |
|---|---|---|
| “Something went wrong. Please try again.” | PHP/database exception; the response is intentionally generic | `docker compose logs app`; look for `Support chat error` |
| “The support assistant is unavailable right now.” | AI service returned a non-200 result, timed out, or returned no usable answer | `docker compose logs app ai_service` |
| AI endpoint returns 401 | PHP and AI service do not share the same `AI_SERVICE_SECRET` | Compare environment configuration without printing or sharing secret values |
| Ollama responds 404 to `/api/chat` | Configured model is absent or the name is wrong | `docker compose exec ollama ollama list`; confirm `OLLAMA_MODEL` |
| Chat takes a long time | Local model is generating synchronously on CPU, first-use model load, or a long prompt/answer | `docker stats`, Ollama logs, model settings |
| User is asked to log in or receives 401 | Missing, expired, or invalid JWT | Sign in again; confirm the browser has the app's `access_token` |
| 429 response | More than ten successful requests in the preceding minute for this user | Wait for the rate-limit window to pass |
| Policy answer is absent or incomplete | Policy article is missing, stale, below the similarity threshold, or does not contain that detail | Check `ai_service/kb/*.md` and `RAG_MIN_SCORE` |

During implementation, the deployed app produced the generic PHP error because
the database did not yet have `support_chat_log`; the migration was then
applied. The AI service also initially had no Ollama model, so Ollama returned
404 and the RAG endpoint returned 503. The migration and model were verified,
and a direct cancellation-policy request to `/rag/chat` returned a successful
answer. A complete authenticated browser interaction depends on signing in
through the application.

## 10. Known limitations

- Intent detection is keyword-based and can miss unusual wording, synonyms,
  misspellings, or unsupported languages.
- Although the prompt requests English or Roman Urdu, the embedding model is
  English-oriented and the content is English. Urdu support is not guaranteed.
- Live schedules are limited to the four configured city names and the date
  formats handled by the PHP parser. The date range and result count are
  bounded.
- The database does not store a boarding terminal, so the assistant cannot
  retrieve one.
- Rejection reasons are not stored in the payment schema; the assistant cannot
  know the actual reason a bank rejected a payment.
- The pricing explanation can only use the factors and route facts PHP
  supplies. It must not be used to change or negotiate fares.
- Refund policy is explanatory only; the assistant cannot authorize, issue,
  or promise a refund.
- The source articles currently contain sample policy and support-contact
  values and need review before production use.
- Ollama runs locally in the configured setup and consumes host CPU/RAM. The
  API waits for the full generated response; no token streaming or dedicated
  inference acceleration is currently implemented.
- The chatbot is not guest-enabled and does not connect a human agent or open
  a ticket.
- Prompt instructions reduce unsupported responses but do not eliminate LLM
  errors. Treat database authorization and verified facts—not generated
  wording—as authoritative.

## 11. Verification performed

The implementation was checked during setup:

- The AI service's `/health` endpoint reported healthy.
- The RAG endpoint returned HTTP 200 and a cancellation-policy answer in a
  direct request.
- The configured `qwen2.5:3b` model should be present in Ollama and Compose pulls it automatically.
- The `support_chat_log` table was created by applying the support migration.
- The PHP chat endpoint returned HTTP 401 to an unauthenticated request, as
  expected.
- The AI pricing unit tests passed: 10 tests.
- PHP syntax checks passed for the new support helper and endpoint.

