# Student Management System

A Laravel + Filament admin panel for managing students, courses, and enrollments, with a
Gemini-powered assistant that can read and change the database through plain language.

## Safety model

The assistant is split into read tools and write tools:

- **Read tools** (`search_students`, `list_courses`, `dashboard_stats`) run immediately.
- **Write tools** (`create_student`, `update_student`, `delete_student`, `create_course`,
  `enroll_student`, `update_enrollment`, `delete_enrollment`) never touch the database on the
  first pass. Arguments are normalised to plain JSON, staged as a `pending_actions` row, and
  shown as a confirmation card. Nothing is written until a human clicks **Confirm and apply**.

Every staged write is auditable: the conversation, the exact arguments, the preview text, the
approver, and the result are all persisted.

## Requirements

- PHP 8.3 with `pdo_mysql` (`sudo apt install php8.3-mysql` — the base `php8.3` package ships without PDO drivers)
- MySQL 8
- Composer
- Node 20+ (only needed if you change frontend assets)
- Optional: a local [Ollama](https://ollama.com) instance for offline LLM fallback

## Setup

### 1. Install PHP dependencies

```bash
php8.3 /usr/bin/composer install
```

### 2. Create the database

```sql
CREATE DATABASE student_ms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'student_ms'@'localhost' IDENTIFIED BY 'your_password_here';
GRANT ALL PRIVILEGES ON student_ms.* TO 'student_ms'@'localhost';
FLUSH PRIVILEGES;
```

### 3. Configure the environment

```bash
cp .env.example .env
php8.3 artisan key:generate
```

Set at minimum:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=student_ms
DB_USERNAME=student_ms
DB_PASSWORD=your_password_here
```

### 4. Import the schema and seed data

```bash
php8.3 artisan migrate --seed
```

The seeders are idempotent, so re-running them will not duplicate rows. To hand the schema to a
DBA instead, run the migration first and then export it:

```bash
php8.3 artisan migrate
php8.3 artisan schema:dump          # writes database/schema/mysql-schema.sql
```

Seeded data: 12 courses, 40 students, and 200 enrollments across the current and previous
academic year.

### 5. Create an admin user

```bash
php8.3 artisan make:filament-user
```

Any account can reach the single `admin` panel. `App\Models\User` implements `FilamentUser`, which
Filament requires before it will serve the panel outside the `local` environment.

### 6. Run it

```bash
php8.3 artisan serve
```

Open <http://127.0.0.1:8000/admin>.

## LLM configuration

The assistant uses Google Gemini by default and falls back to a local Ollama model when no API
key is present. Configure it in `.env`:

```dotenv
LLM_DRIVER=gemini
GEMINI_API_KEY=
GEMINI_MODEL=gemini-3.5-flash
GEMINI_BASE_URL=https://generativelanguage.googleapis.com/v1beta

AI_FALLBACK_TO_OLLAMA=true
OLLAMA_BASE_URL=http://127.0.0.1:11434
OLLAMA_MODEL=gemma4
```

With `GEMINI_API_KEY` empty the app uses Ollama. To try that path locally:

```bash
ollama serve
ollama pull gemma4
```

The active provider and model are shown on the dashboard widget and at the top of the assistant
page, so it is always obvious which model is answering.

## Assistant usage

Open **Assistant → AI Assistant** in the sidebar and ask in plain language:

- "Add a student named Ada Lovelace, ada@uni.edu, phone 9876543210"
- "Enroll STU-0001 in CS101 for Autumn 2026"
- "Give John Doe an A in MA101"
- "How many active students do we have?"
- "Delete student STU-0007"

Reads answer straight away. Writes render a card showing the exact field values that will be
saved, with **Confirm and apply** / **Reject**. Destructive operations are highlighted in red and
labelled as destructive.

## Architecture

```
app/
  Enums/                     ChatRole, StudentStatus, EnrollmentStatus, PendingActionStatus, …
  Models/                    Student, Course, Enrollment, ChatConversation, ChatMessage, PendingAction
  Livewire/AssistantChat.php Chat transcript, composer, approval handlers
  Filament/
    Pages/Assistant.php      /admin/assistant
    Resources/               Students, Courses, Enrollments
    Widgets/                 Dashboard stats, chart, recent enrollments, AI status
  Services/Ai/
    AgentLoop.php            Tool loop, staging, confirmation, replay
    ToolRegistry.php         The 10 registered tools
    GeminiClient.php         Gemini REST client
    OllamaClient.php         Local fallback client
    LlmFactory.php           Driver selection
    Tools/                   One class per tool, all extending BaseTool
    ValueObjects/            Part, Turn, LlmResponse, ToolDeclaration, AgentResult
```

### Tool lifecycle

1. The model returns a function call.
2. `normalise()` validates and coerces the raw arguments into pure JSON. It performs no I/O.
3. `preflight()` runs optional database-aware checks (for example "that course code is already
   taken") so the model is told about a doomed request instead of asking a human to approve it.
4. `preview()` produces the human-readable text shown on the confirmation card.
5. For writes, a `pending_actions` row is created and the turn ends.
6. On confirmation, the **stored** arguments are passed straight to `handle()`. The model's
   original text is never re-parsed, so what you approve is exactly what runs.

## Tests

The database-free unit tests run with the default config:

```bash
php8.3 artisan test --testsuite=Unit
```

The feature tests need a real database, so they run against a separate config that leaves the
connection alone instead of forcing in-memory SQLite:

```bash
php8.3 vendor/bin/phpunit -c phpunit.mysql.xml
```

Those feature tests use `DatabaseTransactions`, so every row they create is rolled back and the
seeded data is left untouched.

Coverage worth knowing about:

- `tests/Unit/GeminiClientTest.php` — request shape, headers, the tools block, and response parsing.
- `tests/Unit/PartTest.php` — the part value object in both the Gemini and Ollama dialects.
- `tests/Unit/ToolRegistryTest.php` — registry invariants, including that exactly three tools run
  without approval and that every write tool's normalised arguments survive a JSON round trip.
- `tests/Feature/AssistantApprovalFlowTest.php` — the approval guarantee end to end: a write tool
  stages arguments and leaves the database untouched until approval, rejecting writes nothing,
  reads run immediately, and an unknown tool is reported back to the model instead of throwing.
- `tests/Feature/AdminPanelRenderTest.php` — every admin screen renders with a 200.

## Troubleshooting

| Symptom | Fix |
| --- | --- |
| `could not find driver` | Either you ran `php artisan` instead of `php8.3 artisan`, or the driver is missing. Confirm with `php8.3 -m \| grep pdo_mysql`; if it prints nothing, run `sudo apt install php8.3-mysql`. |
| Every panel page returns 403 | `App\Models\User` must implement `FilamentUser`. It already does; check you have not overwritten it. |
| Assistant says the model is unreachable | Check `GEMINI_API_KEY`, or start Ollama and `ollama pull` the model. |
| `is no longer available to new users` | The model was retired. List what your key can use at `GET /v1beta/models?pageSize=200` and set `GEMINI_MODEL`. The default is `gemini-3.5-flash`. |
| `Proto field is not repeating` | The client sent a tool's argument map as a JSON list instead of an object. See `Part::toGeminiWirePart()`. |
| `Function call is missing a thought_signature` | A `thoughtSignature` was dropped between the model's reply and the follow-up request. See `GeminiClient::parseParts()`. |
| `experiencing high demand` | Transient. Retry, or set `GEMINI_MODEL` to another flash model your key can reach. |
| Dashboard widgets are empty | Run `php8.3 artisan migrate --seed`. |
| Blank styling | Run `npm install && npm run build`. |
| Feature tests error on SQLite | Use `-c phpunit.mysql.xml`; this PHP build has no `pdo_sqlite`. |
