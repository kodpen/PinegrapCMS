---
name: cron-start-wait
description: Cron jobs run from the command line wait 0-40 s fixed for the install before init.php, so sites on one hosting account do not start together; --now skips it
---

## Does a cron-started run start at once?
- No. `job.php`, `email_campaign_job.php` and `update_search_index.php`, run from the command line, first wait a number of seconds fixed for the install, 0 to 40 (`pg_cron_start_wait_seconds()`, pure: crc32 of the software directory's path), before `init.php` loads. Why and the figures: `cron-jobs-start-together.md`.
- No wait for a run from the browser or by URL, for a job `job.php` dispatches in its own process (`PG_CRON_DISPATCH`), or with the argument `--now` (`pg_cron_start_wait_applies()`, pure). At most once per process.
- The wait counts in no time budget: `pg_cron_start_wait()` defines `PG_CRON_STARTED` after it, and `pg_cron_clock()` starts there; `job.php` sets its clock after `init.php`.
- Lives in `includes/cron_start_wait.php`, loaded before `init.php` (no database, no `lang()`); its gate is `PG_CRON_ENTRY`, which the three entry files define, or `PG_FUNCTIONS_DIR` for the tests.

Tests: `tests/cron_start_wait_test.php`.

Related: docs/memory/platform/cron-jobs-start-together.md, docs/memory/platform/scheduled-job-resume.md
