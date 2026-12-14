# Enrolment Sync

Loads enrolment CSV exports from a student information system into PostgreSQL.
One import core is shared by a CLI, a small HTTP API and a React UI.

```
Upload -> Parse -> Validate -> Diff preview -> Apply
```

Every CSV row is classified as `create`, `update`, `unchanged`, `skip` or `conflict`, each with a reason code, before anything is written. Design choices and every ambiguity found in the brief are in [DECISIONS.md](DECISIONS.md); how AI tools were used is in [AI_USAGE.md](AI_USAGE.md).

## Architecture

```
src/
  Domain/     Enrolment, RowResult, Action and Reason enums
  Import/     CsvReader -> Validator (+ Normalizer) -> DuplicateDetector -> DiffEngine
              ImportService ties the steps together (preview and apply)
  Database/   Connection, Schema, EnrolmentRepository (the only place with SQL)
  Cli/        bin/sync argument handling and output
  Http/       /api/preview and /api/apply
web/          React + TypeScript (Vite), talks to the HTTP API only
```

- `ImportService::preview()` and `ImportService::apply()` are the only entry points. The CLI and HTTP API call them; the UI calls the HTTP API. No business rules live in controllers or in React.
- Files are streamed: the CSV is read twice (pass 1 finds role conflicts, pass 2 classifies rows), rows are diffed against PostgreSQL in chunks of 1000, so memory stays flat. A 200,000-row file peaks at about 47 MB under `memory_limit=128M`.
- Apply runs in one transaction that holds a PostgreSQL advisory lock, so concurrent imports are serialised and the result of each is truthful. A unique constraint and a guarded upsert protect the table even without the lock.

## Setup

### Docker (recommended)

```bash
docker compose up --build
```

| Service | URL / port |
| --- | --- |
| UI (Vite) | http://localhost:5173 |
| API | http://localhost:8080 |
| PostgreSQL 16 | localhost:5432 |

The API container installs Composer dependencies and creates the schema on start. The UI proxies `/api` to the API container.

### Without Docker

Requirements: PHP 8.4 (8.3 also works) with `pdo_pgsql` and `mbstring`, Composer, PostgreSQL 16, Node 22.

```bash
composer install
export DB_HOST=localhost DB_NAME=sync DB_USER=sync DB_PASSWORD=sync
php bin/sync create-schema
php -d memory_limit=128M -d upload_max_filesize=128M -d post_max_size=128M -S localhost:8080 -t public public/index.php
cd web && npm install && npm run dev
```

## Configuration

All settings are environment variables.

| Variable | Default | Meaning |
| --- | --- | --- |
| `DB_HOST` | `localhost` | PostgreSQL host |
| `DB_PORT` | `5432` | PostgreSQL port |
| `DB_NAME` | `sync` | Database name |
| `DB_USER` | `sync` | Database user |
| `DB_PASSWORD` | `sync` | Database password |
| `LOG_FILE` | `php://stderr` | Where JSON-lines import logs are written |
| `IMPORT_LOCK_TIMEOUT_MS` | `300000` | How long an import waits for another running import before giving up |
| `UPLOAD_DIR` | `var/uploads` | Where the API keeps previewed uploads |
| `TEST_DB_NAME` | `sync_test` | Database used by the test suite (created if missing, truncated by tests) |
| `VITE_API_TARGET` | `http://localhost:8080` | API the Vite dev server proxies `/api` to |

## Using the UI

Open http://localhost:5173, choose a CSV and press **Preview import**. Use the action chips, the Action/Reason selects and the search box to inspect rows. **Apply import** writes `create` and `update` rows. **Download rejects.csv** gives every `skip` and `conflict` row with its original columns plus `reject_line`, `reject_action`, `reject_reason` and `reject_detail`; fix the rows and upload the file again.

## Using the CLI

```bash
php bin/sync create-schema
php bin/sync import --file sample/enrolments_sample.csv --dry-run --format=json
php bin/sync import --file sample/enrolments_sample.csv --format=text
```

With Docker: `docker compose exec api php bin/sync import --file sample/enrolments_sample.csv --dry-run --format=json`.

- `--dry-run` never writes to the database; it works even before `create-schema`.
- `--format=json` prints `{"rows":[{"line":1,"action":"create","reason":"ok"}]}`; `line` is the 1-based data row, header excluded. `--format=text` (default) prints one readable line per row plus a summary.
- Exit codes: `0` success, `1` runtime error (missing file, bad header, database problem), `2` invalid command-line arguments.

## HTTP API

| Request | Response |
| --- | --- |
| `GET /api/health` | `{"status":"ok"}` |
| `POST /api/preview` (multipart field `file`) | `{"token", "rows": [{line, action, reason, detail, changed, data}], "summary"}` |
| `POST /api/apply` with `{"token": "..."}` | `{"summary": {...}}` |

The token identifies the exact file that was previewed; apply only works for a token issued by preview.

## Tests

```bash
vendor/bin/phpunit                          # everything, about a minute
vendor/bin/phpunit --exclude-group slow     # skips the 200,000-row memory test
vendor/bin/phpunit --testsuite unit         # no database needed
cd web && npm test                          # UI helpers (filters, rejects.csv)
```

With Docker: `docker compose exec api vendor/bin/phpunit`. Integration tests need PostgreSQL (same `DB_*` variables) and use their own `sync_test` database.

The suite covers every classification and reason code, database diffing, stale source protection, idempotency, dry run, row numbering, malformed input, the CLI contract, the HTTP API, concurrent imports against a real PostgreSQL, and a 200,000-row import under `memory_limit=128M`.

## Not included

No authentication, deletion of enrolments, or background workers; the brief does not ask for them. The optional MCP server is not implemented.
