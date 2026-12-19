---
name: db-guard-hunt
description: Bug hunt of includes/db_guard.php (2026-12-19): what was fixed (log race, outage length, stuck file, cron, API and MCP answers, mysqli text on the page), what read clean, what was left
---

## What did the hunt fix?
- Error log: the one-line-a-minute test read the mtime, then touched; every request of the burst that fills the pool read the old mtime and logged. Now the stamp is the file's content under `LOCK_NB` (`pg_db_guard_log_due()`).
- Recovery row length: measured to now, so a one-second blip at night was logged as an eight-hour outage by the first visitor of the morning. `pg_db_guard_outage_seconds()`: to now while the breaker is open, else to the last failure (the file's mtime).
- A breaker file the request cannot remove (cron under another user, read-only folder) marked a recovery on every healthy request: a firewall row per request. Now no mark; an error-log line once a minute.
- A re-trip read the mtime PHP had cached from `pg_db_guard_check()`'s stat: `clearstatcache()` after the write.
- Cron (`job.php`, `*_job.php`) while open got the HTML page on stdout with exit code 0. Now one plain line on stderr and exit code 1.
- `api.php`, an `X-Requested-With` fetch and an `Accept: application/json` caller got HTML; now a JSON 503 `{status, error, message, retry_after, reference}` (`pg_db_guard_answer_kind()`).
- The Site API is `integration.php`, not `api.php` (the panel's endpoint): after the hunt a Site API client with no or `*/*` Accept still got HTML, and an `application/json` one the flat shape that has no `error.code` (issue #16686, PR #16699). Now `integration.php`, `mcp.php`, `mcp_compact.php` and the site-root `/mcp.php` get the API's envelope whatever they accept (`waf-db-guard-connection-failures.md`).
- A wrong password (1045), unknown database (1049) or host (2005): `db_connect()` printed the mysqli text (database user and host) to every visitor and nothing reached a log. Now the text goes to the error log once a minute, never on the page; `router.php` logs the same. The page and its 500 stay.

## What read clean?
- States: closed; open for `DB_UNAVAILABLE_BACKOFF` (5-300 s, default 30) from the last failure; one probe per 3 s under a non-blocking lock; a failed probe re-trips and keeps the outage's start. A hiccup keeps the site down at most about 3 s after the database is back.
- Only 1040/1203/1226/2002/2003/2006/2013 trip; 1045/1049 do not (memory and code agree). Fast failures retried twice (150/400 ms), a failure over 1 s not.
- Clock moved: an mtime or probe stamp in the future counts as expired.
- PHP 8.1+ throwing: `pg_db_guard_connect()` catches; `init.php` and `router.php` set `MYSQLI_REPORT_OFF`. Host strings (`p:`, socket) pass to `mysqli_connect()` untouched.
- 503 with Retry-After, no-store, no path or credentials; `data/` has `deny from all` (Apache); the files hold only times and error numbers.
- `pg_db_guard_check()` is latched, so `router.php` + `init.php` count once. `get_file.php` runs behind `router.php`'s check.

## What was left?
- A cron run as root creates state files the web user cannot rewrite; the breaker then cannot re-trip until removed. Making them world-writable would let other hosting users hold a site on 503; left.
- Retry-After says the window (30 s) although a probe usually brings the site back within 3 s.
- nginx without the shipped rules does not read `data/.htaccess`; a web-root rule question, not the guard's.

Related: docs/memory/waf/waf-db-guard-connection-failures.md
