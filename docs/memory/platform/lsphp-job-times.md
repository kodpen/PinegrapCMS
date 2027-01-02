---
name: lsphp-job-times
description: A job started by lsphp in a crontab line has a job's times, not a web request's: model calls, MCP servers, carried requests, the wait for the database and font files ask pg_command_line() (#24337)
---

## Which time does a job have that `lsphp` runs?
- The same as under `php`. Every place that gives a job more time than a web request asks `pg_command_line()` (`answer-first-lsphp.md`), never `PHP_SAPI === 'cli'`: that is false for `lsphp job.php`.
- Symptom before #24409: an assistant said a slow outside server could not be reached, and a task of many steps moved on by one or two calls a tick, where the same job ended well under `php`.

## Which places are they?
- `ws_ai_call_timeout()`: one model call, at least 240 s in a job. Felt only where `PG_AI_CALL_TIMEOUT` is under 240; without it both have 500 s.
- `ws_mcp_ask_tool_run()` and `ws_assist_outside_mcp_run()`: one call of an outside server, 45 s in a job, 15 s in a web request.
- `ws_requests_carry()`: the requests a tick carries on, 240 s or 20 s.
- `pg_db_guard_wait_back()` after an outside answer, 120 s or 20 s: `senders-wait-for-database.md`.
- `pg_image_font_request_time()` (`includes/fn/image_font_fetch.php`): the fetch of font files.
- `tests/lsphp_job_times_test.php` runs them as `lsphp` does, and as web requests that pretend to be a job.

## What was tried on a real `lsphp` (OpenLiteSpeed's, the whole `job.php`)?
- An outside server that answers after 25 s: cut at 15 s before, answered in 25 s now, as under `php` (confirmed 1, 2027-01-02).
- Six model calls of 8 s: three in the first tick before, all six in one tick now (confirmed 1, 2027-01-02).
- A model call of 28 s with `PG_AI_CALL_TIMEOUT` 20: cut at 20 s before, answered now (confirmed 1, 2027-01-02).
- A page opened through OpenLiteSpeed with `?--now&argv=job.php` stays a web request with the short times (confirmed 1, 2027-01-02).

## Which `PHP_SAPI` checks stay?
- Those that choose what a job prints, and the gates (firewall, installer, audit, sign-in): they give no time.

Related: docs/memory/platform/answer-first-lsphp.md, docs/memory/platform/senders-wait-for-database.md, docs/memory/workspace/workspace-ai-call-timeout.md
