---
name: general-job-parts
description: The general job (job.php) runs in named guarded parts; one that ends the process shows "Stopped in: <part> — <error>" with Copy on System Status, in the site log and the alert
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

## When is a failure written to the site log?
- Once per distinct failure (`pg_job_stop_key()`: part, type, file, line, message) a day (`PG_JOB_STOP_RELOG`), thrown or fatal; the 20 newest keys are kept. PHP's own fatal line (`pg_error_shutdown()`) is still written as before.

## Where is the stop point shown?
- System Status, Scheduled Tasks, the General job's row: a red line "Stopped in: <part> — <type>: <message> (<file relative to the software>:<line>)" under the label, with a Copy button (`pg_copy_button()`), while `pg_job_stop_now()` gives one: until a later tick runs every part. Drawn by the row's `note` in `pg_system_status_detail_row()`.
- The stopped-job alert (`cron_stalled`): when the general job is the stopped one, the detail ends with the same line (`pg_ops_alerts_check_cron()`).
