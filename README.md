# Handoff: multi-tenant AI helpdesk (Laravel)

Companies upload their help documents, paste one `<script>` tag on their website, and visitors get answers
**grounded in those documents**, with the source shown. When the AI is not confident, it does not guess: the
chat becomes a ticket in the agent inbox with the whole conversation attached, and the agent's reply appears
in the customer's chat.

![Landing page](docs/screenshots/landing.png)

| Customer chat widget | Agent inbox |
|---|---|
| ![Chat widget](docs/screenshots/widget.png) | ![Agent inbox](docs/screenshots/inbox.png) |

> Screenshots show the interface with sample data. The project also has a dark theme
> ([inbox](docs/screenshots/inbox-dark.png)) and works on phone-width screens.

## What it does

- **Answers from your own documents only.** Uploaded PDF, text and Markdown files are split into chunks,
  embedded and stored in PostgreSQL with **pgvector**. A question is matched against the company's chunks and the
  model is told to answer from that text alone.
- **Refuses to guess.** If the best match is below a similarity threshold, the model says it can't answer, the
  AI provider is down, or the company has used its monthly token budget, the chat is handed to a human instead.
- **Handoff, not dead ends.** Escalation creates a ticket (open, pending, resolved) with the full conversation.
  Agents reply from the inbox; the customer sees the reply in the same chat.
- **Many companies, one app.** Every company's data is isolated. Tests prove one company cannot read, open or
  delete another's tickets, documents or widget.
- **One line to install.** The chat widget is a single script that runs in a Shadow DOM, so the host site's CSS
  can't break it.

## How it works

```mermaid
flowchart LR
    V[Visitor on customer site] -->|widget key| W[widget.js]
    W -->|POST /api/widget/chat| API[Laravel API]
    API --> R[Retriever: embed question, pgvector cosine search, this tenant only]
    R --> C{Best match above threshold?}
    C -- yes --> L[Gemini writes the answer from the retrieved text]
    L --> A[Answer with source]
    C -- no --> E[Escalate: create ticket]
    L -- model says it cannot answer --> E
    API -. provider error or budget used .-> E
    E --> I[Agent inbox]
    I -->|reply| W
```

**Document ingestion** runs in a queue, never in a web request:

```mermaid
sequenceDiagram
    participant Owner
    participant API as Laravel API
    participant Q as Queue worker
    participant G as Gemini embeddings
    participant DB as PostgreSQL + pgvector
    Owner->>API: Upload document
    API->>DB: Save document (status: pending)
    API-->>Owner: 201 Created
    API->>Q: Dispatch ProcessDocument
    Q->>Q: Extract text, split into overlapping chunks
    Q->>G: Embed chunks
    Q->>DB: Replace chunks and vectors, status: ready
    Note over Q,DB: On failure the job retries, then marks the document failed with the reason
```

## Design decisions

| Decision | Why |
|---|---|
| **The AI provider sits behind an `AiClient` interface** | The app depends on its own contract, so Gemini can be swapped and tests use a fake client with no network. |
| **Tenant isolation lives in one global scope** (`TenantScope`) | Controllers can't forget a `where tenant_id`. Creating tenant data without a tenant throws, and the vector search refuses to run without one. |
| **Escalation is a first-class result, not an error** | `AnswerService` returns `answer` or `escalate(reason)`. The reason (`low_confidence`, `model_declined`, `ai_error`, `token_limit`) is stored on the ticket. |
| **Slow work goes to queues** | Parsing and embedding run in `ProcessDocument` with retries and a failed status the user can see. |
| **Visitor text is treated as data** | The prompt tells the model to ignore instructions inside the question and history. |
| **Tickets are idempotent** | A unique constraint on `conversation_id` plus `firstOrCreate` means two simultaneous low-confidence messages produce one ticket. |
| **Cost is capped per company** | Token use is recorded per message and checked against a monthly limit. The chat endpoint is rate limited. |
| **Vector search in production, plain PHP in tests** | pgvector with an HNSW index on PostgreSQL. The fast test suite on SQLite uses a PHP cosine fallback, and CI also runs the full suite on real pgvector. |

## Data model

```mermaid
erDiagram
    TENANTS ||--o{ USERS : has
    TENANTS ||--o{ DOCUMENTS : owns
    DOCUMENTS ||--o{ CHUNKS : "split into"
    TENANTS ||--o{ CONVERSATIONS : has
    CONVERSATIONS ||--o{ MESSAGES : contains
    CONVERSATIONS ||--o| TICKETS : "escalates to"
    USERS ||--o{ TICKETS : "assigned to"

    TENANTS { string name string widget_key bigint monthly_token_limit }
    USERS { string role "owner or agent" }
    DOCUMENTS { string status "pending, processing, ready, failed" int chunk_count }
    CHUNKS { text content vector embedding "768 dimensions, HNSW index" }
    CONVERSATIONS { uuid public_token string status "ai or escalated" }
    MESSAGES { string role "customer, assistant, agent" json sources decimal confidence int tokens }
    TICKETS { string status "open, pending, resolved" string reason }
```

Every table except `tenants` carries a `tenant_id`.

## API

| Area | Endpoint | Notes |
|---|---|---|
| Auth | `POST /api/auth/register`, `POST /api/auth/login` | Registering creates a company, its owner and a widget key. Rate limited. |
| Staff (Sanctum token) | `GET /api/me` | Current user and company, with usage this month. |
| | `GET/POST/DELETE /api/documents` | Only owners can upload or delete. |
| | `GET /api/tickets`, `GET /api/tickets/{id}` | Tickets with the whole conversation. |
| | `POST /api/tickets/{id}/reply`, `PATCH /api/tickets/{id}` | Reply as an agent, change status. |
| Widget (widget key) | `POST /api/widget/chat`, `GET /api/widget/messages` | Public, per-company rate limit. Never returns internal fields. |

## Tech stack

Laravel 13 on PHP 8.5, PostgreSQL 16 with pgvector, database queue, Laravel Sanctum, Google Gemini API
(chat and embeddings), `smalot/pdfparser`, plain HTML, CSS and JavaScript for the console and widget (no build
step), PHPUnit, Laravel Pint, Docker Compose and GitHub Actions.

## Tests and CI

29 tests with 103 assertions, using a fake AI client so no network or API key is needed. They cover:

- tenant isolation (rows, tickets, documents, widget keys)
- document ingestion (queued, idempotent re-processing, failure on files without text)
- the chat rules (answer with source, escalate when not covered, model declines, provider outage, token budget)
- that the widget never exposes internal fields

GitHub Actions runs three jobs on every push: the suite on SQLite, the suite on a real PostgreSQL with
pgvector, and a Pint code-style check.

## Run it locally

Needs PHP 8.4+ (with `pdo_pgsql`, `mbstring`, `intl`, `zip`), Composer, Docker and a free
[Gemini API key](https://aistudio.google.com/apikey).

```bash
git clone https://github.com/kumartanishq07-commits/support-ai.git
cd support-ai
composer install
cp .env.example .env
php artisan key:generate
docker compose up -d                       # PostgreSQL with pgvector
```

Set these in `.env` (use the host port that `docker-compose.yml` maps; change it there if 5433 is taken):

```ini
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5433
DB_DATABASE=support_ai
DB_USERNAME=support
DB_PASSWORD=secret
QUEUE_CONNECTION=database
GEMINI_API_KEY=your-key-here
```

```bash
php artisan migrate
php artisan db:seed --class=DemoSeeder     # demo company, sample document, prints a widget key
php artisan serve                          # terminal 1
php artisan queue:work                     # terminal 2: processes uploaded documents
php artisan test
```

Open `http://localhost:8000/`, then **Open the console** and use the demo login `owner@acme.test` / `password`.
Try the customer side at `http://localhost:8000/demo.html?key=<the widget key the seeder printed>`.

If chat answers fail with a 404 from Google, model names change often: set `GEMINI_CHAT_MODEL` in `.env`
to a current model from the [Gemini model list](https://ai.google.dev/gemini-api/docs/models).

## Project layout

```
app/Services/        AnswerService (RAG rules), Retriever (pgvector), GeminiClient, Chunker, EscalationService
app/Models/          Tenant, Document, Chunk, Conversation, Message, Ticket (+ TenantScope)
app/Jobs/            ProcessDocument (extract, chunk, embed, store)
app/Http/            Controllers, widget-key and tenant middleware
config/support_ai.php  Thresholds, chunk size, budgets, rate limits
public/              Landing page, console (app.html), widget.js, demo store
tests/               Feature tests (isolation, ingestion, chat) and unit tests
```

## Roadmap

- Live inbox updates over WebSockets. The server already emits an `InboxUpdated` event; the inbox currently
  refreshes every 5 seconds.
- Analytics (answered versus escalated, top unanswered questions) and SLA timers.
- Subscription billing per company.
- Deployed demo.
