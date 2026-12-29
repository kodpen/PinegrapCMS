---
name: general-job-failed-query
description: A failed query in one part of the general job (job.php) is thrown, so the parts behind it run; what is given back (transaction, locks), and why a lost database connection still ends the run (#20994)
module: job_parts
---

## Why did one failed query keep the parts behind it from running?
- `db()` ends the process on a failed query (`output_error()`), so the part's `catch` never saw it, and every tick stopped at the same place: `campaign_profile_switch` kept nine parts from running after the update (#20994).
- Now `pg_job_part()` turns `pg_error_throws(true)` on: `output_error()` throws, the part is written to the site log as failed and the next part runs.

## Where is it turned off?
- `pg_job_parts_done()`, before the dispatched job, which is a whole request of its own; and `pg_job_part_shutdown()`, when the process ends inside a part. Entering a part turns it on again whatever the part before left.

## What does a failed part give back?
- Everything the connection held, as the end of the process did: `pg_job_part_give_back()` sends `ROLLBACK`, opens a new connection (`pg_db_guard_reopen()`) and closes the old one. Open transaction, table and named locks, `sql_mode`, isolation level, time zone, user variables and temporary tables are gone with it. Without it the next `START TRANSACTION` would commit the half-done work of the failed part.
- No new connection to be had: the run ends in that part, as with a lost one.
- A lock kept as a row of `cron_runs` stays until it runs out or its shutdown handler releases it, as before.

## What about a lost connection?
- It ends the run at once: `pg_job_part_failed()` asks `pg_db_guard_stop_if_lost()` first (exit code 1, the part kept as the stop point), so no row of failed parts follows.

## What does the site log line say?
- "Query failed." with MySQL's error number, and the file and line that asked (`pg_job_thrown_place()`), not `core.php`, where every failed query is thrown. MySQL's own text can hold a value of a row, so it stays in the server's error log.
- The number is named only when there is one (`pg_job_errno_note()`). A part that closed its own connection has none: PHP 8 throws there, PHP 7 answers nothing with a warning, and the line ended in an empty "(MySQL )".
- The job's own answer (the cron mail, the page of a run by hand) names the part too, on every run: `pg_job_part_answer()`.
- System Status shows no stop point for it: the run reached its end.

## Is something sent again when the write after it keeps failing?
- The same as before the change, as the process ended at the same place. Bounded: the mail queue (a claim older than 15 minutes counts as an attempt), SMS and WhatsApp (the row becomes uncertain), and what claims before it sends (reminders, daily mails, comment and stock notices).
- Also bounded: outgoing webhooks, staff and visitor push, the ActivityPub outbox, ad conversions and the accounting sync count the attempt as they claim the row, before the send (read in code, 2026-12-29).
- Not looked at again since #21055: an automatic shipping label, then asked for before its row was written.
