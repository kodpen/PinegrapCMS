---
name: content-translation-google-lasting-error
description: A Google Cloud Translation error that trying again cannot mend (bad key, refused pair, 400/401/403 but no rate or quota limit) ends the update at once and hands it to the fallback engine (#14818)
module: translate
---

## What happens when Google refuses an update's texts?
- `pg_tr_google_request()` marks the error `lasting` through `pg_tr_google_error_lasting($status, $body)` (pure); `pg_tr_google_translate()` gives it back in its `&$lasting` argument.
- Lasting before any item of the update is `done`: `pg_tr_job_run_server()` calls `pg_tr_job_fail()` with Google's message, the waiting texts are skipped and the fallback engine takes them at once.
- Lasting after other texts went through (a text Google refuses on its own): only that batch's texts fail with Google's message; the update goes on and closes as usual.
- Passing: the update keeps its texts, writes the error on the update and the next run (screen or 5-minute job) tries again. The first batch without an answer ends the call while nothing came back yet, so a closed service costs one 40-second wait, not one a batch (#18279, `tests/translate_google_down_test.php`).

## Which errors are lasting?
- HTTP 400, 401 and 403, unless a reason in the body is a rate or quota limit. Everything else (429, 5xx, 404, no answer at all) is passing.
- Reasons read: `error.status`, `error.errors[].reason`, `error.details[].reason`. Passing ones come from Google's documented global error list (`concurrentLimitExceeded`, `dailyLimitExceeded`, `limitExceeded`, `quotaExceeded`, `rateLimitExceeded`, `servingLimitExceeded`, `userRateLimitExceeded`, the `…Unreg` and `variableTerm…` ones) plus `RESOURCE_EXHAUSTED`, `RATE_LIMIT_EXCEEDED`, `RESOURCE_QUOTA_EXCEEDED`.
- A wrong key comes back as HTTP 400, `status` `INVALID_ARGUMENT`, `details[].reason` `API_KEY_INVALID` (a real answer, 2026-12-11); no key at all is 403 `PERMISSION_DENIED`. Both are lasting.

## What did it do before?
- Until PR #14938 every batch with no answer and an error was a passing fault: the update resent the same batch every 5 minutes and failed only after a day untouched (`PG_TR_JOB_STALE`); a last text Google refused never let the update close.

## Where is it tested?
- `tests/translate_engines_test.php` (`test_translate_engines_google_error_lasting`).

Related: docs/memory/core/content-translation-fallback-engine.md, docs/memory/core/translate-engines-hunt.md
