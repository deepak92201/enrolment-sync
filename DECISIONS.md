# Decisions

Each entry: what the brief leaves open or inconsistent, what I chose, and why. Rules are applied in the order listed under "Row pipeline".

## Row pipeline

For every data row, in this order:

1. Validation (reason `invalid_email`, `missing_field`, `bad_date`, `ends_before_start`) gives `skip`. A rejected row takes no part in anything below.
2. Role conflict inside the file gives `conflict / role_conflict_in_file`.
3. Duplicate inside the file gives `skip / duplicate_in_file` or `skip / stale_source`.
4. Comparison with the database gives `create`, `update`, `unchanged` or `skip / stale_source`.

## Input

**Extra `notes` column in the sample.** The brief lists nine columns; the sample has a tenth (`notes`). Extra columns are ignored and never stored. Rejecting the sample would be absurd, and inventing a meaning for free text would be worse. The nine listed columns are required: a header without one of them fails the whole file with a message naming the missing columns.

**Header handling.** Header names are matched case-insensitively after trimming, and a UTF-8 BOM is stripped (exports from spreadsheet tools often have one). Column order does not matter.

**Row numbering.** `line` is the 1-based index of data records, header excluded. Entirely blank lines are skipped and do not consume a number. A quoted field with an embedded newline is one record. A row with fewer fields than the header has the missing ones treated as empty (so it becomes `missing_field`); surplus fields are ignored.

**Malformed CSV.** PHP's CSV parser accepts most oddities. The one dangerous case is an unterminated quote, which swallows the rest of the file into one field. A single record larger than 1 MiB aborts the import with `Malformed CSV at data row N`. Nothing is written in that case, because the failure happens while reading, before any write is flushed.

**Bad text encoding.** A required field that is not valid UTF-8, or that contains a NUL byte, cannot be stored in PostgreSQL. The row is rejected as `missing_field`.

## Normalisation

- **Email**: trimmed and lowercased as a whole, local part included. Strictly the local part may be case sensitive, but the brief says emails identify people and the sample treats `USER15@EXAMPLE.COM` as `user15@example.com`. Validity rule: exactly one `@`, a non-empty local part up to 64 characters without whitespace, no leading, trailing or doubled dots in the local part, a domain of at least two dot-separated labels, 254 characters maximum. I deliberately do not use a full RFC 5322 parser; it accepts addresses nobody wants (`user@localhost`, quoted spaces).
- **Display names**: surrounding whitespace removed and inner whitespace collapsed to one space. If the name is entirely lowercase or entirely uppercase it is title-cased, with capitals after a space, hyphen or apostrophe (`o'brien` -> `O'Brien`, `SMITH-JONES` -> `Smith-Jones`). Mixed-case names are kept as written, so `McDonald` survives. Limitation: `MCDONALD` becomes `Mcdonald` and `van der Berg` becomes `Van Der Berg`; there is no rule that is right for every culture, so I only touch names that are clearly shouting or clearly unformatted.
- **Course code**: trimmed and uppercased, so `cs101` and `CS101` are one course. This is an assumption; the brief only shows upper-case codes.
- **Role and status**: trimmed and lowercased before checking against the allowed values.
- **Invalid role or status values** (for example `professor`) have no reason code of their own in the contract, and I did not want to invent one. They are reported as `missing_field` with a detail text naming the field and the allowed values.
- **Several problems in one row**: the first failing check wins, in this order: required fields, email, role/status, dates (`starts_at`, `ends_at`, `source_updated_at`), then `ends_at` before `starts_at`. `ends_at` equal to `starts_at` is allowed.

## Timestamps

- Accepted: `YYYY-MM-DDTHH:MM[:SS]` (a space instead of `T` is also accepted). The date must exist (`2026-02-30` is `bad_date`). Fractional seconds and date-only values are rejected as `bad_date`.
- A value without an offset is local time in `Pacific/Auckland`, converted to UTC. The brief says input has no offset, but files "come from several exporting systems", so an explicit `Z` or `+hh:mm` offset is honoured rather than rejected.
- **Daylight saving.** A local time that does not exist (for example `2026-09-27T02:30:00`, skipped when clocks go forward) is `bad_date`. A local time that occurs twice (autumn clock change) is resolved to the earlier of the two instants, explicitly in code rather than relying on PHP's behaviour, which differs between versions.
- Stored as `TIMESTAMPTZ`; the session time zone is UTC. Source timestamps are compared at whole-second resolution.

## Duplicates, conflicts and stale data inside the file

- **Identity** of an enrolment is normalised email + course code + role.
- **Role conflict**: all valid rows sharing normalised email and course but having more than one distinct role are `conflict`, including repeated rows of the same role. Example from the sample: rows 15 and 16 (`user15@example.com` assistant, `USER15@EXAMPLE.COM` teacher, both `ENG120`). Neither is written; the person needs to say which role is right.
- **Duplicate**: the first occurrence is kept. A later occurrence is `duplicate_in_file`, unless its `source_updated_at` is older than the first occurrence's, in which case it is `stale_source`. A later row that is *newer* is still `duplicate_in_file` and is not used: the brief says the first occurrence wins, and I followed it literally rather than inventing a "newest wins" rule. The comparison is always against the first occurrence.
- Invalid rows are not counted for duplicates or conflicts. A valid row is therefore never a "duplicate" of a row that was itself rejected.
- The brief says `stale_source` is "as above, but the later row has an older source_updated_at". I read "as above" as referring to `duplicate_in_file`.

## Comparison with the database

- A stored row is found by the identity above.
- **Stale**: incoming `source_updated_at` strictly older than the stored one gives `skip / stale_source`, and the stored row is not touched.
- **Equal timestamps**: not stale. If the data differs it is an `update` (the file is the source of truth); if identical, `unchanged`.
- **Newer timestamp, same data**: an `update` that only changes `source_updated_at`. Otherwise a row with an older stored timestamp could later be overwritten by a file whose timestamp falls between the two, which would break "never overwrite newer data".
- Compared fields: first name, last name, `starts_at`, `ends_at`, `status`, `source_updated_at`. The update preview lists which fields change.
- **"The database must match the file" versus deletion.** The brief's classification has no delete action, so rows missing from the file are left alone. The same enrolment in the database under a different role is a separate enrolment, not a conflict; only in-file conflicts are defined.
- `ok` is used for `create`, `update` and `unchanged` alike, although the brief's glossary describes it only as "valid and created".

## Idempotency

Importing a file a second time classifies every valid row `unchanged`; the SQL statements issued for them are none, and `updated_at` does not move. Verified by tests, including at 200,000 rows.

## Concurrency

`apply` runs in a single transaction. The first statement takes `pg_advisory_xact_lock`, so only one import writes at a time; others wait up to `IMPORT_LOCK_TIMEOUT_MS` and then fail with an explanatory message. Because classification happens after the lock is taken, the second of two identical imports sees the first one's rows and reports `unchanged`. Two layers sit behind this:

- `UNIQUE (email, course_code, role)` makes duplicate rows impossible whatever the application does.
- The upsert only overwrites when `stored.source_updated_at <= incoming`, so a stale write can never win even if the lock were bypassed.

I tried the test with the advisory lock removed: data stays consistent (the constraint and the guard hold), but the reports are wrong (35,000 rows reported created for 30,000 stored). That is why the lock is there, and the concurrency test fails without it. Whole-file atomicity (any database error rolls everything back) is a deliberate trade for a possibly long transaction; for the file sizes in the brief it takes seconds.

Dry runs and previews take no lock and write nothing. A preview can therefore be out of date by the time of apply; apply recomputes everything and reports what it actually did.

## 200,000 rows within `memory_limit=128M`

- The CSV is read with `fgetcsv` one record at a time; nothing holds the file or all rows.
- Role conflicts depend on rows that come later, so the file is read twice. Pass 1 records, per email+course, a 3-bit role mask. Pass 2 classifies rows and records, per identity, the first `source_updated_at`. Both maps are keyed by a 16-byte binary hash (xxh128) instead of the full strings; this is the only state that grows with the file (measured at about 38 MB for 200,000 distinct enrolments, most of it PHP hash-table overhead).
- Rows are diffed in chunks of 1000: one `SELECT ... FROM jsonb_to_recordset(...) JOIN enrolments` per chunk and one multi-row upsert per chunk.
- Output is streamed: the dry-run JSON and the API preview are written row by row. The CLI buffers apply output in `php://temp` (spills to disk after 1 MB) until the transaction commits, so it never prints results of a rolled-back import.
- Measured: 200,000 rows, peak 47 MB, about 12 s for a dry run and 14 s for an apply; covered by an automated test with `memory_limit=128M`.
- Limit: state grows linearly with distinct enrolments. Tens of millions of rows would need a temporary table instead; that is more machinery than the brief justifies.

## CLI

- Exact dry-run JSON as specified, one line, no extra fields. Non-dry-run `--format=json` prints the same shape describing what was applied.
- Text format (the default) is one line per row, plus an "Applied: ..." summary for real imports.
- Exit code `2` for usage errors, `1` for runtime errors, `0` otherwise. Rejected rows are results, not errors, so a file full of invalid rows still exits `0`.
- A dry run against a database that has no `enrolments` table treats it as empty and does not create it (the brief says reviewers run against an empty database). A real import without the table fails with a message pointing at `create-schema`.
- Import log: one JSON object per line to stderr (or `LOG_FILE`), at start and finish of each import, with counts, duration and peak memory.

## HTTP API and UI

The brief fixes no endpoints. I chose two operations:

- `POST /api/preview` takes the upload, stores it under its SHA-256 hash, and streams `{token, rows, summary}`. Each row carries `line`, `action`, `reason`, a human `detail`, `changed` fields for updates, and the original `data` (needed for the UI and for rejects.csv).
- `POST /api/apply` takes `{token}`. Apply works on the stored file, so what is applied is exactly what was previewed, and it is the same idea the optional MCP tool describes. Stored uploads are never deleted by the app (a real deployment would add expiry).
- Errors are `{"error": "..."}` with 400 (bad request), 404 (unknown token), 422 (unprocessable file) or 500.
- **rejects.csv** contains every `skip` and `conflict` row (so duplicates and stale rows too, since someone has to look at them), with the original columns followed by `reject_line`, `reject_action`, `reject_reason`, `reject_detail`. It is built in the browser from the preview data. The extra columns are ignored if the file is re-uploaded.
- The preview table renders at most 500 matching rows to keep the page responsive on huge files; filters apply to all rows. Counts are always for the whole file.
- The brief says PHP 8.4. The Docker image is `php:8.4-cli`; I developed and ran the tests on PHP 8.3 and avoided 8.4-only features.

## Brief inconsistencies and gaps

- "The database must match the file" conflicts with the absence of a delete action (see above).
- `stale_source` is defined by reference to the previous bullet ("as above") and is used for two different situations (in-file and against the database); both are implemented.
- `ok` is documented as "valid and is created" but is also needed for update/unchanged.
- No reason code exists for invalid role/status values, or for bad encoding (see above).
- "Normalise display names" does not say how; see the rule above.
- The optional MCP server is not implemented.
