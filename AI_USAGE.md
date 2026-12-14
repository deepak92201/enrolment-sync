# AI usage

I used Claude Code (Anthropic) as a pair programmer for this challenge. I gave it the brief, the starter repository and a working-context file describing the architecture I wanted (small, one import core, no extra abstractions), and I reviewed what it produced slice by slice.

## Where AI helped

- Turning the brief into a list of ambiguities, which became [DECISIONS.md](DECISIONS.md).
- Drafting the first version of the import pipeline, CLI, HTTP API and React page, one logical slice at a time (one commit each).
- The batched SQL: `jsonb_to_recordset` for lookups and `INSERT ... ON CONFLICT DO UPDATE ... WHERE stored <= incoming` for the guarded upsert.
- Writing most of the tests, including the process-based concurrency and 200,000-row memory tests, and the boilerplate for Vite/TypeScript.
- Measuring: generating the 200,000-row file and checking peak memory and run time.

I did not accept the code as written: the decisions (what counts as a duplicate, stale-source semantics, the advisory lock, no deletion) were checked against the brief, and every behaviour in DECISIONS.md has a test.

## Where AI output was wrong

**Daylight-saving ambiguity.** The AI wrote the timestamp conversion with PHP's `DateTimeImmutable` and a unit test asserting that an ambiguous local time (`2027-04-04T02:30:00`, which happens twice when New Zealand clocks go back) resolves to the first occurrence, assuming that is what PHP does. The test failed: PHP picked the second occurrence (one hour later). Rather than flip the assertion to match PHP, I decided the rule should be deliberate and not depend on a runtime detail, so the converter now checks the neighbouring hour and takes the earliest instant that formats back to the same local time. How it was noticed: the failing unit test, written before the behaviour was relied on.

**A concurrency test that proved nothing.** The first concurrency test (800 rows, six parallel imports) passed. To check that it had teeth, I removed the advisory lock and ran it again: it still passed, because the files were small enough that the processes barely overlapped, and the unique constraint hides the race in the stored data. I increased the file to 30,000 rows; with the lock removed the test now fails (35,000 rows reported as created for 30,000 stored), and with the lock it passes. How it was noticed: deliberately breaking the code under test.

**Smaller slips caught by running things.** A test helper built CSV columns in the order of the overrides, not the header, which produced `missing_field` everywhere; a helper named `count()` collided with a final PHPUnit method; a public static method named `testEnv` was picked up as a test. All were caught on the first test run.

## Limits of what I could check

The Docker setup was written but I could not start containers in the environment where the code was produced, so `docker compose up` needs a first run on a machine with Docker. Local verification used PostgreSQL 16 and PHP 8.3.
