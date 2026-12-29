---
name: mail-queue-sending-hunt
description: Bug hunt of e-mail sending settings and the mail queue (2026-12-15): a connected account's size refusal given up at once, Retry's sentence while the queue is inactive; what read clean
module: mail_queue
---

## What was read?
- `includes/fn/mail_queue.php` whole, `email()` and the connected-account send in `includes/fn/mail.php`, `includes/fn/mail_settings.php`, `includes/settings/mail_sending.save.php`, `pg_mail_way_post()` / `pg_mail_campaign_way_post()` in `includes/fn/mail_sending_rows.php`, `pg_smtp_tls_store_port()` / `_moved_port()` / `_repair()`, `mail_job.php`, the queue pass of `job.php`, the Retry and Delete of `messages_sends.php`.
- Test: `tests/mail_queue_sending_hunt_test.php`.

## What did it fix?
- A message too large for the connected account it leaves through was retried six times over about 8.5 hours and the sender heard only at the end. Now `pg_mail_connection_request()` returns `permanent` for the size refusal and `pg_mail_connection_status_permanent()` holds HTTP 413 permanent; `pg_mail_connection_deliver()` returns error and permanent, and `email()` passes it on. Other refusals (sign-in, permission, rate limit, server) are retried.
- Retry on Communication › Sends while no scheduled job works the queue said "could not be sent … it waits until Run now is pressed" also for a message given up at once (permanent failure) or stopped by the send gate, which wait for nothing. `pg_mail_queue_retry_outcome()` reads the row after the send: `given_up` and `blocked` have their own sentences; `unsent` stays for a message that waits.

## What read clean?
- The claim and stale-claim race, the retry ladder and the give-up notices, the send gate split, the property encoding, the queue/sync decision (since changed: `mail-queue-hourly-job.md`), the kept SMTP password rule (the username may change, `smtp-kept-password.md`), the number checks of the ports and Max., the campaign job define, the moved port of a TLS repair across a batch.

## What was left?
- Delete of a row in `sending` while a run is sending it tells its handler `failed`, then the run tells `sent`; the window is one send and the last word is right, so it was left.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/mail-queue-permanent-errors.md
