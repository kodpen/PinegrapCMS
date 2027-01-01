---
name: cron-start-wait
description: Cron jobs run from the command line wait 0-40 s fixed for the install before init.php, so sites on one hosting account do not start together; --now skips it
---

## Does a cron-started run start at once?
- No. `job.php`, `email_campaign_job.php` and `update_search_index.php`, run from the command line, first wait a number of seconds fixed for the install, 0 to 40 (`pg_cron_start_wait_seconds()`, pure: crc32 of the software directory's path), before `init.php` loads. Why and the figures: `cron-jobs-start-together.md`.
- With `JOB_TIME_LIMIT` in `data/config.php` the longest wait is a tenth of it, at most 40 (`pg_cron_start_wait_max()`, pure, reads the file's text: the constant is not defined yet). Under a limit of 30 s a wait of 35 s ended every run before the job began (#22651).
- No wait for a run from the browser or by URL, for LiteSpeed's `lsphp` in the crontab line (it names itself `litespeed`, so it starts at once), for a job `job.php` dispatches in its own process (`PG_CRON_DISPATCH`), or with the argument `--now` (`pg_cron_start_wait_applies()`, pure). At most once per process.
- The wait counts in the limit of a runner: with `JOB_TIME_LIMIT` set, `pg_cron_clock()` starts at `REQUEST_TIME_FLOAT`, whatever start `job.php` names (`pg_cron_clock_start()`, pure). Counted from after the wait, a pass meant to stop in time was killed up to 40 s early: its place and its lock were lost (#22651). Without the setting the wait counts in no budget (`PG_CRON_STARTED`): PHP's own limit does not count sleep.
- Lives in `includes/cron_start_wait.php`, loaded before `init.php` (no database, no `lang()`); its gate is `PG_CRON_ENTRY`, which the three entry files define, or `PG_FUNCTIONS_DIR` for the tests.

Tests: `tests/cron_start_wait_test.php`.

Related: docs/memory/platform/cron-jobs-start-together.md, docs/memory/platform/scheduled-job-resume.md
