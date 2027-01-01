---
name: sms-code-sent-at-once
description: An SMS one-time code leaves as the request ends, after the answer, through the queue's own sender; what a server that cannot answer first does, and when the general job takes over
module: sms_codes
---

## When does a one-time code go out?
- At once (#24314): `pg_sms_code_send()` queues the `otp` row, keeps the hash in the session, and `pg_sms_code_after_answer()` leaves the row's send to the end of the request. Cash on delivery (`sms_code.php`) and sign-in (`mfa.php`) alike; neither file knows of it.
- Before, only the general job sent it: up to a minute's wait, and with a job every 10 minutes 4 %, every 15 minutes 36 % expired before the next run (calculated).
- No second way of sending: `pg_sms_queue_send_row($id, $provider)` claims, sends and records one row for the queue's run and for the code. Asking limits are unchanged, each request sends at most the message it queued.

## What happens at the end of the request?
- `pg_sms_code_send_queued()`: the session is written and closed, `pg_finish_request()`, then the send.
- Whether the visitor waits is asked with `pg_finish_request_works()`, not read from `pg_finish_request()`: that answers false too when the performance monitor has sent the answer already.
- Where the visitor waits (mod_php, CGI, IIS) the provider gets `pg_sms_code_wait_limits()`: 3 seconds to connect, 8 in all, in place of 10 and 20 (`pg_sms_http_limits()`). A connection not made reached nobody, so the job tries again; a request cut after it was written is `uncertain` and never sent again, so it gets the longer part.
- Errors and log lines are written in the panel's language (`pg_staff_lang()`); an exception goes to the error log.

## What if it did not go?
- Nothing reached the provider: queued again a minute later by the queue's ladder (1, then 5 minutes), sent by the general job, dropped at `expires_at`. Without a job running it is tried once.
- Refused, or uncertain: as for every message of the queue, not sent again by itself.
- A job running at that moment: the claim (`status = 'queued'` in the UPDATE) lets one of the two send.

## What does the customer read?
- "A code is on its way to your phone number ending in …": it is said before the send, so it does not say "was sent".

## How was it verified?
- `tests/sms_code_sent_at_once_test.php` runs the real functions over SQLite with a stand-in provider. No real SMS was sent.

Related: docs/memory/platform/sms-codes.md, docs/memory/platform/sms-outbox-queue.md, docs/memory/platform/answer-first-lsphp.md
