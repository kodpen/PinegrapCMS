---
name: failed-query-answer
description: What a request or scheduled job answers when a database query fails: output_error() asks the guard first, API code database_unavailable, pg_db_failed() for the jobs (#18185)
module: core, cron
---

## What does a request answer when its connection is lost half way?
- The guard's answer (`includes/db_guard.php`), never "Query failed": `output_error()` in `includes/fn/core.php` calls `pg_db_guard_stop_if_lost()` first. A page and a panel screen get the "Temporarily unavailable" page, `api.php` its JSON, the Site API and MCP `database_unavailable`, all 503. A job run from the command line writes one line to stderr and ends with exit code 1.
- Before, API clients got an HTML page and reported a broken answer (issue #18185).
- `pg_error_throws()` and the SEO render still get an exception: that check comes before the guard.
- The installer and the update do not load the guard, so they show their own error with the database's reason. `output_error()` asks for the function first; keep it so.

## And once the Site API or MCP is running?
- `api_fail_if_database_lost()` (`includes/api/bootstrap.php`) answers `database_unavailable` after a failed query when the connection was lost and returns otherwise. Called by `api_query()` and before both `not_installed` answers: those said `server_error`, or that the upgrade had not been run.

- Any other failed query of the shared helpers (a lock held too long, a deadlock) is thrown by `output_error()` when `PG_API_ENTRY` and `api_fault_guard()` are there, so it is 500 `server_error` in JSON (PR #22893). Before, the client got the status 200 with an HTML sentence, the request log had no line, and the Idempotency-Key answered 409 `idempotency_in_progress` for five minutes.
- `api_fault_throwable()` takes back an open transaction first (`api_fault_roll_back()`): the log row and the released key written inside it would go with it.

## How does a scheduled job handle a failed query?
- The db helpers (`db()`, `db_items()` …) do it themselves. A query run with `db_q()` or `mysqli_query()` ends in `or pg_db_failed()` (`includes/fn/core.php`): the reason goes to the error log, the answer is `output_error()`'s plain sentence. `membership_job.php` and `recurring_payment_job.php` use it.

## Where does the database's own text go?
- A database error is written to the log and never shown to the reader. `get_file.php` writes it in its own `output_error()`, as it does not load `functions.php`; other code uses `pg_db_failed()`. `output_error()` in `core.php` adds it only with Verbose Database Errors (`DEBUG`) or during an install or update.

## How is a connection lost at the Nth query tried on a sandbox?
- A small TCP proxy before MariaDB that closes the connection at its Nth COM_QUERY packet, and a second PHP server started with `-d mysqli.default_port=<proxy port>` and `DB_HOST` 127.0.0.1. Asking each address with N from 1 to 30 finds every place that answers otherwise.
- A job killed that way keeps its `cron_runs` lock until it expires: set `locked_until` to 0 between runs, or the next run ends at once and looks good.

Test: `tests/db_failed_query_answer_test.php`. Related: docs/memory/platform/database-briefly-unreachable-hunt.md, docs/memory/api/api-database-unavailable.md
