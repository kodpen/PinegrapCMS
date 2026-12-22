---
name: content-translation-passing-error
description: A time-out or rate limit midway in an update (Google, Pinegrap AI): the texts not reached stay waiting; the scheduled Translations job skips only the failed engine's updates
module: translate
---

## What happens to an update when a later request of a turn times out or meets the rate limit?
- `pg_tr_job_run_server()` writes the answers that came. The texts without one stay waiting, the error stays on the update and the run ends; the next run (the screen's or the 5-minute job's) goes on with them.
- An answer that came and is refused by `pg_tr_accept_result()` still fails its own text.
- Before, only a turn with no answer at all left its texts waiting: with some answers there, each text not reached was marked failed with the time-out's message and went to the fallback engine or waited for "Try again with the failed ones" (#18234).
- A lasting error is another matter: `content-translation-google-lasting-error.md`.

## Does one engine on hold stop the other engine's updates?
- No. `pg_tr_jobs_run_due()` remembers an engine whose run ended with an error and skips its other updates in this run, whether or not texts went through first; the other engine's updates are worked in the time left.
- Before, the run ended at the first update that met an error with nothing done, so a paused Pinegrap AI (its allowance used up, a hold until the renewal) kept every later Google update waiting (#18235).

## Where is it tested?
- `tests/translate_jobs_passing_error_test.php`: both functions with stand-in engines and an in-memory store.

Related: docs/memory/core/content-translation-google-lasting-error.md, docs/memory/core/content-translation-jobs-duplicates.md
