---
name: mail-queue-hourly-job
description: An e-mail waits in the queue only when a job is known to come again soon (its last four runs); the room of one request; 'queue' => 'wait'
module: mail_queue
---

## When does a `'queue' => true` e-mail wait for the job?
- When a job that works the queue (`job` or `mail_job`) ran in the last 15 minutes **and comes again soon**: `pg_mail_job_soon()`, whose pure rule is `pg_mail_job_comes_soon()`. Each job is judged alone: its last four runs, three gaps between them, none over 1,020 seconds.
- Otherwise it is sent at once. Fewer than four known runs, a gap that is negative (the clock was set back) and a stopped job all mean "at once": that costs a second, a wrong wait costs an hour.
- A five-minute cron that missed one run (a gap of 600 s) still queues.

## Where are the runs kept?
- `cron_runs` holds one time a job. `pg_cron_ran()` moves the time before it to the marker rows `<job>_before1` … `_before3`, for `job` and `mail_job` only (`pg_cron_kept_runs()`); `job` keeps nine, for its card's interval (`platform/general-job-interval.md`). No column was added.

## What was wrong?
- Issue #23020: only "did a job run in the last 15 minutes" was asked. With a job once an hour, an order placed ten minutes after it had its e-mails wait fifty minutes.

## What if a request has many e-mails, or the mail server does not answer?
- While a job runs but not soon, one request sends at most five e-mails and spends at most ten seconds on them (`pg_mail_now_room()`); the rest wait for the job. A server that takes the connection and never greets is left after 10 seconds (`pg_smtp_tls_connect_short()`) and tried once, not once a message: four e-mails took 15 seconds in all, a probe of the port included.
- One that did not leave for a reason that may pass goes to the queue and the caller hears true; a permanent refusal follows `mail-refused-kept.md`.
- With no job in the last 15 minutes nothing changed: every e-mail of the request is sent in it.

## Which caller must never send in the request?
- One that plans hundreds of rows because a job runs: it passes `'queue' => 'wait'`, which waits for any job that ran in the last 15 minutes (`stock_notify.php`: a sale's checkout must send no back-in-stock notice).
- `pg_mail_job_alive()` still means "a job ran in the last 15 minutes" and is what such a plan asks. `pg_mail_waits_for_job()` answers for one message.
- Whether the last `email()` was queued or sent: `pg_mail_last_queued()` (`withdrawal_receipt.php`).

Related: docs/memory/core/mail-refused-kept.md, docs/memory/ui/mail-queue-paging.md, docs/memory/platform/sms-outbox-queue.md
