# Support AI: how to compose and run this project

## Quick start (recommended): one command

1. Install: PHP 8.3+ (with `pdo_pgsql`), Composer, Docker Desktop (running), Git.
   On Windows run the next command in **Git Bash**.
2. Extract the zip, open a terminal **inside the extracted `support-ai` folder** and run:

```bash
bash setup.sh
```

The script builds the whole project in a new folder next to this one (`support-ai-app`): it creates a fresh
Laravel app, installs the packages, copies this code in, writes `.env` (it asks for your free Gemini key),
starts PostgreSQL + pgvector in Docker, creates the tables, creates the demo company and runs the tests.
When it finishes it prints how to start the app. Then skip to **"Push to GitHub"** (step 10) below.
`support-ai-app` is the folder you push, not the folder you extracted.

Everything below the line is the same procedure done by hand. Use it if the script stops somewhere,
or to understand what the script did.

---

This folder is an **overlay**: it contains only the files *you* write on top of a fresh Laravel project.
Follow the manual steps in order. The order matters (step 3 must come before step 4).

> **Important, read first.** I wrote and checked this code without being able to install Laravel
> (my sandbox could not reach Packagist). What *is* verified: all 40 PHP files pass `php -l`, the JavaScript
> parses, and the chunker and similarity logic run correctly in a standalone harness.
> What is *not* verified: running the full Laravel test-suite. **Your first `php artisan test` (step 9) is the
> real check.** If anything fails, paste me the error and I will fix it.

---

## 0. What you need installed

| Tool | Version | Check with |
|---|---|---|
| PHP | 8.3 or newer, with extensions `pdo_pgsql`, `mbstring`, `intl`, `zip` | `php -v` and `php -m` |
| Composer | 2.x | `composer -V` |
| Docker Desktop | any recent | `docker -v` |
| Git | any | `git --version` |
| Gemini API key (free) | | https://aistudio.google.com/apikey |

## 1. Create a fresh Laravel project

```bash
composer create-project laravel/laravel support-ai
cd support-ai
git init && git add . && git commit -m "Fresh Laravel"
```

## 2. Install the framework features we use

```bash
php artisan install:api            # installs Sanctum (API tokens) + routes/api.php. Say YES to run migrations.
composer require smalot/pdfparser  # reads text out of PDF uploads
# (Reverb / install:broadcasting is NOT needed yet; it comes in Phase 5b, when we make the inbox real-time.)
```

## 3. Copy this overlay on top of the project

Copy **everything inside this `support-ai` folder** into your Laravel project, and choose **overwrite** when asked.
Folder structure you are adding:

```
app/Contracts/AiClient.php               <- the only thing the app knows about "an AI provider"
app/Support/TenantContext.php            <- "which company is this request for?"
app/Models/                              <- Tenant, User, Document, Chunk, Conversation, Message, Ticket
app/Models/Scopes/TenantScope.php        <- adds WHERE tenant_id=... to every query (data isolation)
app/Models/Concerns/BelongsToTenant.php  <- trait that turns the scope on + sets tenant_id on create
app/Services/                            <- Chunker, TextExtractor, GeminiClient, Retriever, AnswerService, EscalationService
app/Jobs/ProcessDocument.php             <- queued: extract -> chunk -> embed -> store vectors
app/Events/InboxUpdated.php              <- broadcast to the agent inbox
app/Http/Controllers/                    <- Auth, Document, WidgetChat, Ticket
app/Http/Middleware/                     <- ResolveWidgetTenant, SetTenantFromUser
app/Policies/DocumentPolicy.php          <- owner vs agent permissions
app/Providers/AppServiceProvider.php     <- bindings, middleware aliases, rate limiter, channel auth
config/broadcasting.php                  <- minimal log/null broadcasting so events work before Reverb
config/support_ai.php                    <- thresholds and model settings (tune here)
database/migrations/                     <- 3 migration files
database/seeders/DemoSeeder.php          <- demo company + sample document
routes/api.php
public/widget.js                         <- the embeddable chat widget
public/inbox.html                        <- agent console (tickets, documents, embed code)
public/demo.html                         <- a fake customer website to try the widget
tests/                                   <- FakeAiClient, helpers, 3 feature-test files, 1 unit-test file
phpunit.xml  docker-compose.yml  .github/workflows/ci.yml  docs/sample-docs/acme-help.md
```

## 4. Configure `.env`

Open `.env` and apply the lines from **`env.additions.txt`** (change the existing `DB_*` lines, add the new ones).
Paste your Gemini key into `GEMINI_API_KEY=`.
Also add the same keys (without secrets) to `.env.example`, because CI copies that file.

## 5. Start the database

```bash
docker compose up -d
docker compose ps        # postgres should say "healthy"
```

## 6. Create the tables

```bash
php artisan migrate
```

This creates tenants, users (+ `tenant_id`, `role`), documents, chunks (with a real `vector(768)` column and an
HNSW index), conversations, messages and tickets.
Error `extension "vector" is not available`? You are not on the pgvector image. Re-check step 5 and that
`DB_PORT=5432` points at the Docker container, not a local PostgreSQL.

## 7. Seed the demo company

```bash
php artisan db:seed --class=DemoSeeder
```

It prints a login (`owner@acme.test` / `password`) and a **widget key**. Copy the widget key.

## 8. Run it (three terminals)

```bash
php artisan serve          # terminal 1: the web app on http://localhost:8000
php artisan queue:work     # terminal 2: processes documents (the seeded document is waiting for this)
```

1. Open **http://localhost:8000/inbox.html** and log in. Under **Documents**, wait until *Acme help centre* shows `ready`.
2. Open **http://localhost:8000/demo.html?key=YOUR_WIDGET_KEY**.
3. Click the chat bubble and ask:
   - `What is your refund policy?` -> answered from the document, with a *Source:* line.
   - `Do you sell gift cards for Mars?` -> not in the docs, so it escalates and says a human will reply.
4. Go back to **inbox.html -> Tickets**. The ticket appears within 5 seconds. Reply to it; the reply shows up in the chat widget.

## 9. Run the tests

```bash
php artisan test
```

Tests use SQLite in memory and a **fake AI**, so they are fast, free and need no API key. CI also runs them on real
PostgreSQL + pgvector. Then format the code so the Pint check in CI passes:

```bash
./vendor/bin/pint
```

## 10. Push to GitHub (turns on CI)

```bash
git add . && git commit -m "Support AI: multi-tenant RAG helpdesk"
git remote add origin https://github.com/<you>/support-ai.git
git push -u origin main
```

The Actions tab should show three green jobs: sqlite tests, pgvector tests, Pint.

---

## How one chat message flows (know this for interviews)

```
widget.js  --POST /api/widget/chat + X-Widget-Key-->  ResolveWidgetTenant (key -> tenant, sets TenantContext)
   -> rate limit per key+IP
   -> WidgetChatController: find/create Conversation, store the customer Message
   -> if a human already owns the chat: notify agents, stop (bot stays quiet)
   -> AnswerService:
        1. token budget left this month?            no -> escalate (token_limit)
        2. Retriever: embed question, pgvector top-4 (tenant-scoped)
        3. best similarity >= 0.60 ?                no -> escalate (low_confidence), LLM is NEVER called
        4. Gemini answers using only those chunks   says ESCALATE -> escalate (model_declined)
        5. any exception (outage)                   -> escalate (ai_error)
   -> answered: save assistant Message with sources + token count
   -> escalated: save fallback Message, create Ticket, fire InboxUpdated event
```

## The design decisions worth being able to explain

1. **Tenant isolation lives in one place** (`TenantScope` + `BelongsToTenant`). Controllers never write `where tenant_id`.
   The tenant comes from the widget key or the logged-in user, **never from request input**. Creating tenant data
   with no tenant in context throws (fails closed). `TenantIsolationTest` proves company A cannot read or delete company B's data.
2. **The AI sits behind an interface** (`AiClient`). Switching to OpenAI = one new class + one line in `AppServiceProvider`.
   Tests swap in `FakeAiClient`.
3. **The bot is not allowed to guess.** A similarity threshold decides *before* the LLM is called, which also saves money.
   Tune `min_similarity` in `config/support_ai.php` against your own documents.
4. **Slow work is queued.** Upload returns `202` immediately; embeddings run in `ProcessDocument` with retries, backoff
   and a `failed()` hook that records the error on the document.
5. **Prompt-injection awareness.** Visitor text is wrapped in `<question>` tags and the system prompt says to treat it as data.
6. **Cost control.** Each assistant message stores its tokens; each tenant has a monthly limit; the widget endpoint is rate limited.
7. **Escalation is a feature, not an error.** Every failure path ends in a human ticket instead of a dead end.

## Known limits (be honest about these in interviews)

- The inbox refreshes by **polling every 5 seconds**. The server already broadcasts `InboxUpdated` on a private
  per-tenant channel (see `AppServiceProvider`); wiring Laravel Echo + Reverb into `inbox.html` is the next upgrade (Phase 5b).
- The widget also polls (every 4 s while open) for agent replies.
- Scanned PDFs (images) have no text; they fail with a clear message. OCR is a possible extension.
- No billing, analytics or SLA timers yet (planned extensions).
- `inbox.html` is intentionally a single plain file. Rebuilding it with Inertia + React is a good showcase upgrade.

## Troubleshooting

| Symptom | Cause / fix |
|---|---|
| Document stays `pending` | `php artisan queue:work` is not running |
| Document `failed`: 404 / model error | Model name retired. Check https://ai.google.dev/gemini-api/docs/models and set `GEMINI_CHAT_MODEL` / `GEMINI_EMBED_MODEL` |
| Document `failed`: vector dimension error | Embedding size must equal the `vector(768)` column. Keep `embed_dimensions` = 768 or migrate fresh after changing it |
| Everything escalates | Threshold too strict for your docs: lower `min_similarity` (try 0.5), or check the document is `ready` |
| Widget shows "Sorry, something went wrong" | Wrong widget key (401), or the API returned 429 (rate limit) / 500 (check `storage/logs/laravel.log`) |
| Widget on another domain cannot connect | Check `config/cors.php` allows `api/*` (Laravel's default does) and `APP_URL` is correct |
| `php artisan test` fails on `users` columns | Run `php artisan migrate:fresh` once, then re-run tests |

## Suggested commit order (looks great on GitHub)

1. `chore: scaffold Laravel, Sanctum, docker-compose`
2. `feat: tenants, scope and isolation tests`
3. `feat: document ingestion job + chunker`
4. `feat: RAG answer service with confidence rule`
5. `feat: widget API + embeddable widget.js`
6. `feat: tickets + agent inbox + broadcasting`
7. `ci: GitHub Actions (sqlite + pgvector + pint)`
8. `docs: README with architecture and ER diagram`
