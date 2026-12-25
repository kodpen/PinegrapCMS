---
name: general-job-parts
description: The general job (job.php) runs in guarded parts; a stop names part and error on System Status, log and alert; a stopped general job weighs in the System Status figure
module: job_parts
---

## What symptom did this fix?
- One part of `job.php` that ended the process (fatal error, time limit) stopped every part after it and the dispatched jobs, and the finish (`pg_cron_ran('job')`) was never recorded. System Status read "Problem · 7 days ago" for a week and nothing said where it stopped (#15531).

## How are the parts run?
- Each pass of `job.php` sits between `pg_job_part('<name>'); try {` and `} catch (Throwable $pg_job_thrown) { pg_job_part_failed(...); }`, at global scope (the files the parts load expect it). The part's own lines keep their old indentation so the guard moves no line.
- A thrown error is written to the site log (level `error`) and the next part runs. `finish` is the part around `pg_cron_ran('job')`.
- `tests/job_parts_test.php` checks every `pg_job_part()` has its catch and `pg_job_parts_done()` comes before `pg_cron_dispatch_next()`. A new pass gets a part of its own.

## What happens when a part ends the process?
- `pg_job_part()` arms a shutdown handler (`pg_job_part_shutdown()`) and holds 64 KB it frees first, for the memory limit case. On shutdown inside a part it keeps the part and `error_get_last()` (type, message without PHP's stack trace, file, line; 500 characters) as the stop point. No fatal error (an `exit()` inside a part): "the process ended without a PHP error".
- Kept in `data/temp/job_stop.json` (`stop`, `cleared`, `logged`), under `flock()`. No request data: the site log line has no URL, IP or account. No schema change.
- `pg_job_parts_done()`, after the last part and before the dispatched job, marks the stop point past (`cleared`). A dispatched job's exit is not the general job's stop.

## Does a failed query count as thrown?
- No: `db()` ends the process through `output_error()`, so the part's catch never sees it. No tick skips the part a former one stopped in: the parts behind it wait until that query works again (#20994, tried on MySQL 8.0.46).

## When is a failure written to the site log?
- Once per distinct failure (`pg_job_stop_key()`: part, type, file, line, message) a day (`PG_JOB_STOP_RELOG`), thrown or fatal; the 20 newest keys are kept. PHP's own fatal line (`pg_error_shutdown()`) is still written as before.

## Where is the stop point shown?
- System Status, Scheduled Tasks, the General job's row: a red line "Stopped in: <part> — <type>: <message> (<file relative to the software>:<line>)" under the label, with a Copy button (`pg_copy_button()`), while `pg_job_stop_now()` gives one: until a later tick runs every part. Drawn by the row's `note` in `pg_system_status_detail_row()`.
- The stopped-job alert (`cron_stalled`): when the general job is the stopped one, the detail ends with the same line (`pg_ops_alerts_check_cron()`).

## What does a stopped general job cost the System Status figure?
- Symptom: a site whose general job and 24 jobs had been silent for a week read 98 on the gauge, as Scheduled Tasks charged one housekeeping weight (6) of about 270 (#15530).
- `pg_ops_cron_score_charge()` (`ops_alerts.php`) adds to the penalty and to the weight that ran: 18 (`cron_general`) for a stopped general job, and 6 for each stopped job behind it past the first. That site now reads about 62; with every job fresh the figure is unchanged. The figure itself: `pg_system_status_score()`.
- Stopped is the alert's reading (`pg_ops_cron_expected()`: switched-off or unselected jobs never count), but the jobs behind a stopped general job count, and a week past the limit still counts.
- The Scheduled Tasks chip's panel then opens on "The general job has not finished for <n days>." (`lead`) and its "Open it" leads to the Scheduled jobs row (`pgset-cron`).
