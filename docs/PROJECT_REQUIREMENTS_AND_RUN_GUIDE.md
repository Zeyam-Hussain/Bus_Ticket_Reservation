# AllRide Project Requirements and Run Guide

This document describes everything another developer or server operator needs to run the AllRide Bus Ticket Reservation project.

## 1. Purpose

AllRide is a Dockerized bus-ticket reservation application containing:

- React and Vite customer/admin frontend
- PHP 8.3 and Apache REST API
- PostgreSQL database
- FastAPI AI and dynamic-pricing service
- Ollama local LLM fallback
- Optional Gemini LLM provider
- SMTP email delivery for OTP and account-related operations

## 2. Hardware and system requirements

### Minimum development environment

- 64-bit operating system
- 4 CPU cores
- 8 GB RAM, 16 GB recommended
- 15 GB free disk space
- Internet access for the first Docker build and model downloads
- Docker Engine 24 or newer
- Docker Compose v2
- Git
- A modern browser

Ollama downloads and runs a language model locally. Systems with less memory may experience slow responses or startup delays.

### Supported development approaches

- Linux, macOS, or Windows with Docker Desktop and WSL2
- Docker is the recommended and tested setup
- Node.js 22 and npm are required only for frontend development outside the Docker build
- PHP, PostgreSQL, Python, and Composer do not need to be installed locally when using Docker

## 3. Required software

| Software | Requirement | Purpose |
|---|---|---|
| Git | Latest stable | Clone and update the repository |
| Docker Engine | 24+ | Run application containers |
| Docker Compose | v2 (`docker compose`) | Build and manage the stack |
| Node.js | 22+ | Optional local Vite development |
| npm | Included with Node.js | Optional frontend dependency management |
| Modern browser | Chrome, Edge, Firefox, or Safari | Application access |

Verify Docker:

```sh
docker --version
docker compose version
docker info
```

## 4. Required network ports

| Port | Use | Exposure |
|---|---|---|
| `8080` | AllRide web application | `127.0.0.1:8080` |
| `5433` | PostgreSQL host access | `127.0.0.1:5433` |
| `8000` | AI service | Internal to Docker network only |
| `11434` | Ollama | Internal to Docker network only |

Port `8080` and `5433` must be available. The AI service and Ollama should not be exposed publicly.

## 5. Required credentials and services

### Database

Create a database password for `DB_PASS`. The Docker database service creates the database and application user automatically on a new PostgreSQL volume.

### Security secrets

Generate separate, long random values for:

- `JWT_SECRET_KEY` — signs user authentication tokens
- `ADMIN_CREATION_SECRET` — permits administrator account creation
- `AI_SERVICE_SECRET` — authenticates PHP-to-AI internal requests
- `DB_PASS` — PostgreSQL application password

Never reuse a production secret as an example value, and never commit `.env` to Git.

### SMTP email

A working SMTP account is required for OTP and email-related features.

For Gmail:

- Use an account App Password instead of the normal account password
- `SMTP_AUTH=true`
- `SMTP_SECURE=tls`
- `SMTP_PORT=587`

### Optional Gemini provider

Set `GEMINI_API_KEY` and `GEMINI_MODEL` to use Gemini as the primary LLM provider.

Gemini is optional because Ollama is configured as the fallback provider. For fully local operation, leave `GEMINI_API_KEY` empty and ensure Ollama starts successfully.

## 6. Environment configuration

From the repository root:

```sh
cp .env.example .env
```

Edit `.env` and configure at least:

```dotenv
APP_ENV=development
ALLOWED_ORIGIN=http://localhost:8080

DB_NAME=bus_reservation_system
DB_USER=bus_app
DB_PASS=replace-with-a-long-random-password

JWT_SECRET_KEY=replace-with-a-random-secret
ADMIN_CREATION_SECRET=replace-with-a-random-admin-secret
AI_SERVICE_SECRET=replace-with-a-long-random-internal-secret

GEMINI_API_KEY=
GEMINI_MODEL=gemini-3.8-flash
OLLAMA_URL=http://ollama:11434
OLLAMA_MODEL=qwen2.5:3b

SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_AUTH=true
SMTP_SECURE=tls
SMTP_USER=your-address@gmail.com
SMTP_PASS=your-google-app-password
SMTP_FROM=your-address@gmail.com
SMTP_FROM_NAME=AllRide

APP_TIMEZONE=Asia/Karachi
EMBEDDING_MODEL=sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2
RAG_MIN_SCORE=0.40
INTENT_MIN_SCORE=0.62
```

Do not leave sample password or SMTP values in a deployed environment.

## 7. First-time installation

```sh
git clone <repository-url>
cd Bus_Ticket_Reservation
cp .env.example .env
# Edit .env with real secrets and SMTP credentials
docker compose up --build -d
```

On the first startup, Docker will:

1. Build the PHP 8.3 and Apache application image
2. Install PHP Composer dependencies
3. Build the React frontend
4. Start PostgreSQL and initialize `database/schema.sql`
5. Download the configured Ollama model
6. Download/load the configured fast embedding model
7. Start the AI service

Startup time can be longer while Ollama and embedding models are downloaded.

## 8. Verify the installation

```sh
docker compose ps
docker compose logs --tail=100 app ai_service db ollama
docker compose exec db sh -lc 'pg_isready -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
curl -fsS http://localhost:8080/ >/dev/null
curl -fsS http://localhost:8080/api/health.php
```

Open:

- Application: http://localhost:8080
- PostgreSQL host: `localhost:5433`

## 9. Create an administrator

1. Open http://localhost:8080.
2. Register a customer account.
3. Use `ADMIN_CREATION_SECRET` through the application's administrator-registration flow.
4. Enter the received OTP and verify the email account.

The exact registration procedure may vary depending on the current user interface. The API intentionally requires the secret and OTP rather than accepting administrator creation from a normal registration form.

## 10. Database migrations

A fresh database receives `database/schema.sql` automatically when the PostgreSQL Docker volume is initialized.

For an existing database volume, apply migrations explicitly:

```sh
# Dynamic pricing tables
cat migrations/002_dynamic_pricing.sql | docker compose exec -T db sh -lc 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"'

# Support chat rate-limit log
cat migrations/002_support_chat.sql | docker compose exec -T db sh -lc 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"'

# Complaint system tables
cat migrations/003_bus_complaints.sql | docker compose exec -T db sh -lc 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
```

For an existing database created before OTP column changes, also review:

```text
migrations/upgrade_users_table_otp.sql
```

Do not recreate a PostgreSQL volume unless the database can be discarded.

## 11. Application services

Common commands:

```sh
# Start or update the stack
docker compose up --build -d

# Display container status
docker compose ps

# Follow logs
docker compose logs -f app ai_service db ollama

# Open a PostgreSQL shell
docker compose exec db sh -lc 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'

# Stop containers while preserving data
docker compose down

# DANGER: permanently delete database and Ollama volumes
docker compose down -v
```

## 12. Frontend development mode

The Docker production frontend is sufficient for normal use. For Vite hot reload:

```sh
npm ci --prefix bus_frontend
docker compose up -d db app
npm run dev --prefix bus_frontend
```

Open the URL printed by Vite. API requests beginning with `/api` are proxied to `http://localhost:8080`.

Frontend checks:

```sh
npm run lint --prefix bus_frontend
npm run build --prefix bus_frontend
```

## 13. Test the chatbot

Run AI unit tests:

```sh
docker compose exec -T ai_service python -m unittest discover -s tests -v
```

Run the PHP acceptance script where its environment and database prerequisites are available:

```sh
docker compose exec -T app php tests/acceptance_test.php
```

Basic chatbot verification:

1. Sign in.
2. Open AllRide Support.
3. Send `Assalamoalikum`; expect a greeting.
4. Send `What is artificial intelligence?`; expect a general answer.
5. Send `Available buses from Karachi to Lahore`; expect live route facts.
6. Send `Assalamoalikum` immediately afterward; expect a greeting rather than repeated route results.

## 14. Runtime configuration reference

| Variable | Required | Default | Purpose |
|---|---|---|---|
| `DB_NAME` | Yes | `bus_reservation_system` | PostgreSQL database name |
| `DB_USER` | Yes | `bus_app` | PostgreSQL application user |
| `DB_PASS` | Yes | None | PostgreSQL password |
| `JWT_SECRET_KEY` | Yes | None | Authentication token signing |
| `ADMIN_CREATION_SECRET` | Yes | None | Administrator registration authorization |
| `AI_SERVICE_SECRET` | Yes | None | PHP-to-AI private authentication |
| `SMTP_HOST` | Yes | None | SMTP server |
| `SMTP_PORT` | Yes | `587` | SMTP server port |
| `SMTP_AUTH` | Yes | `true` | SMTP authentication |
| `SMTP_SECURE` | Yes | `tls` | SMTP encryption |
| `SMTP_USER` | Yes | None | SMTP username |
| `SMTP_PASS` | Yes | None | SMTP password or App Password |
| `SMTP_FROM` | Yes | None | Outgoing sender address |
| `SMTP_FROM_NAME` | No | `Bus Reservation System` | Outgoing sender name |
| `GEMINI_API_KEY` | No | Empty | Gemini provider key |
| `GEMINI_MODEL` | No | `gemini-3.8-flash` | Gemini model name |
| `OLLAMA_MODEL` | No | `qwen2.5:3b` | Local fallback model |
| `EMBEDDING_MODEL` | No | Multilingual MiniLM | RAG embedding model |
| `RAG_MIN_SCORE` | No | `0.40` | Minimum RAG similarity score |
| `INTENT_MIN_SCORE` | No | `0.62` | Semantic intent threshold |
| `APP_TIMEZONE` | No | `Asia/Karachi` | Application date/time timezone |

## 15. Repository layout

```text
api/                    PHP REST endpoints
bus_frontend/           React/Vite frontend
config/                 Shared PHP configuration and support logic
database/schema.sql     Fresh database schema
migrations/             Existing-database SQL upgrades
docs/                   Implementation and operational documentation
ai_service/             FastAPI, RAG, pricing, and LLM code
ai_service/kb/          Markdown knowledge-base articles
Dockerfile              PHP application and production frontend image
docker-compose.yml      Complete container topology
.env.example            Environment variable template
README.md               Basic project overview and commands
tests/                  Acceptance and test documentation
```

## 16. Security and deployment notes

- Never commit `.env`, API keys, passwords, JWT secrets, or SMTP credentials.
- Use a different random value for every secret.
- Do not expose PostgreSQL, Ollama, or FastAPI ports outside Docker.
- Serve the application through HTTPS in production.
- Restrict `ALLOWED_ORIGIN` to the real production website origin.
- Use real, privacy-reviewed data before enabling live dynamic pricing.
- Keep the dynamic-pricing model in `shadow` or `off` mode for development and demonstrations until it is validated.
- Add reverse-proxy request limits and log retention controls before public deployment.

## 17. Troubleshooting

### Port already in use

Check which process is using ports `8080` or `5433`, stop it, or change the public host mapping in `docker-compose.yml`.

### Database data does not appear in a fresh environment

The schema is loaded only when the PostgreSQL volume is first created:

```sh
docker compose down
docker compose up -d db
```

If schema or migration changes are needed on an existing volume, run the appropriate migration manually rather than deleting the volume.

### Ollama model download is slow or fails

Check:

```sh
docker compose logs ollama
docker compose exec ollama ollama list
```

Confirm enough disk space and memory are available. The container attempts to pull `OLLAMA_MODEL` during startup.

### Gemini is unavailable

The service first attempts Gemini and then Ollama. A missing Gemini key is not fatal as long as Ollama is healthy.

### SMTP/OTP failures

Verify `SMTP_HOST`, `SMTP_PORT`, `SMTP_AUTH`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASS`, and `SMTP_FROM`. For Gmail, use an App Password.

### AI service is unhealthy

Check:

```sh
docker compose logs ai_service
docker compose ps ai_service ollama
```

Confirm the Ollama model is downloaded and `AI_SERVICE_SECRET` matches the value in both the app and AI service environment.

### Frontend is not showing recent changes

The Docker image builds the frontend during image creation:

```sh
docker compose up --build -d app
```

For active development, use the Vite development server instead.
