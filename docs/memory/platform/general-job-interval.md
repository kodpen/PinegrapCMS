---
name: general-job-interval
description: How often the general job (job.php) really comes: measured from its last ten runs, said on the Scheduled jobs card; no step of it may wait for a fixed minute of the clock
module: cron, maintenance_settings_fold
---

## May a step of the general job wait for a fixed minute of the clock?
- No. A host may start `job.php` every 5 or 15 minutes and on offset minutes (`1-59/5`, `7-59/15`), and a command-line run waits up to 40 s before it loads (`cron-start-wait.md`), so a given minute may never come. A step that runs less often than every tick keeps the time of its last run.
- The pattern: read a `config_text` row, leave when it is younger than the interval, take it with `pg_config_text_claim()` (of two ticks side by side one wins). Examples: `ws_site_keeper_look()`, `pg_profile_flow_followers_look()` (row `campaign_followers_look`).
- Until #24334 the followers' pass asked for `date('i') % 10 === 0` and never ran on such a line. `tests/general_job_interval_test.php` refuses `date('i')` and its like in `job.php`.

## May a step wait for an hour of the clock?
- Only when its look comes once in every hour of the clock, as the rebuild of the visitors table does (`pg_visitor_shrink_due()`), or when it is due "from that hour on" (the returns pass of the sales watch, from 03:00). Both were read for #24334 and stay.

## How is the interval known?
- It is measured, never read from a schedule line, which the site cannot see. `cron_runs` keeps the general job's last ten runs (`job`, `job_before1` … `_before9`, `pg_cron_kept_runs()`); `pg_cron_ran()` moves them all in the one write that records the run (before: three writes more). `mail_job` keeps four.
- `pg_maintenance_cron_interval()` (pure): the length more than half of the gaps share, three at least; gaps count as alike within a fifth (25 s at least), as a run is stamped at its end. One late or missed run or one by hand changes nothing once four runs are known and agree.
- 0, not known: fewer than four runs, gaps under 45 s (clicks), no majority, or a job silent for longer than three of its intervals (ten minutes at least). After a changed schedule line the new interval shows once it holds the majority of the ten runs.

## Where is it said?
- The closed Scheduled jobs row and the open card's line under the command say the same words, `pg_maintenance_cron_pace()`: "Runs every 15 minutes", or "Runs, last at 14:05" where it is not known.
- System Status and `GET /meta` name the last run and whether it is late, no interval: nothing there to contradict. "Stopped" keeps its two hours (`stale_after`).

Related: docs/memory/platform/cron-jobs-start-together.md, docs/memory/platform/cron-start-wait.md, docs/memory/core/mail-queue-hourly-job.md, docs/memory/ui/settings-maintenance.md
