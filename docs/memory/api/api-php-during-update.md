---
name: api-php-during-update
description: A request to api.php that fails because an update, Repair Software or a rollback replaced files under it answers 503 "updating", not 500 (#23595)
module: update, errors
---

## What does a request to api.php answer when files are replaced under it?
- 503, `Retry-After: 30`, `{"status":"error","code":"updating","message":…,"retry_after":30}` (PR #23609). Before, the fatal of the mixed old and new files was a 500 with an empty body.
- Only a request that fails is answered so. One that runs through while files are placed keeps its answer: refusing every request in the window is the owner's (`platform/update-replace-window.md`).
- It covers a request that began before and one that begins during the placing, and one that fails after the run ended if it began before the end.
- The error is still written to `data/temp/php_errors.log` first.

## Can a write have happened before the 503?
- Yes. The request ran until it failed, so a row may be saved and the rest not. The message says to look first.
- `api.php` has no general idempotency key. Only the Workspace writes that carry `send_key` have one (`includes/panel/sent_once.php`), and a request that ended in a fatal error keeps no answer there: a retry runs again. `Idempotency-Key` belongs to the Site API, not to `api.php`.

## What tells it that an update is running?
- What the updater already holds, no marker of its own: `data/temp/update_files_run.json` at phase `place`, and the lock on `data/temp/update_files.lock`. `includes/update_fault.php` reads them only after a fatal error.
- Not `update_replacing.json`: it also covers the minutes of unpacking, and stays 15 minutes after a run that died.
- Memory, the time limit and an exception somebody threw stay a 500 also while files are placed (`pg_update_fault_fits()`).

## How long can an update that died keep the answer at 503?
- Not at all where the server can lock files: the lock goes with the process, and the next fatal is a 500 (sandbox, updater killed with `kill -9` while placing). Where it cannot, 120 s from the run's last sign (`PG_UPDATE_FAULT_UNLOCKED`).
- A request that does not fail never looks at the marker, so the API is never closed.

## What does a normal request pay?
- One small include and one shutdown function: about 0.07 ms with opcache, 0.17 ms without (sandbox, PHP 8.6). No file look, no query.

## Why is the status sent as a whole header line?
- For a fatal error PHP sets its own `HTTP/1.0 500` line, and `http_response_code(503)` does not replace it: the body said "updating" under a 500. `header('HTTP/1.1 503 …', true, 503)` does.

## What is left as it was?
- An update started from a release older than #17277 (2026.3.1, where #23595 was seen): its own code writes the files and holds neither the claim nor the lock, so such a request still ends in a 500.
- `integration.php` and `mcp.php`: `includes/api/fault.php` writes the 500 in several places, with its body and the idempotency record, so it is no one-line call. The webhook receivers: not tried.
- The calls `software_update` and `software_rollback`, whose screen reads the failure itself, and an answer whose headers are already out.

Tests: `tests/update_fault_test.php`.
