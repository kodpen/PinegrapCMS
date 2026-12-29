---
name: mail-refused-kept
description: No scheduled job and the mail server refuses: the e-mail is kept as a failed row with Retry and told once on the bell; the keep_refused modes, the sender's notice, a confirmation asked again
module: mail_queue
---

## What happens to a refused e-mail on a site without a scheduled job?
- `email()` with `'queue' => true` sends at once while no job is alive (`pg_mail_job_alive()`; a job that runs but not soon: `mail-queue-hourly-job.md`). Refused, the message is kept by `pg_mail_keep_refused()` as a `mail_outbox` row and shown on Communication › Sends with its reason and Retry. Before, only the Site Log had a line (#18248).
- The row is `failed`, never `queued`: nothing would send a waiting row, and a job set up weeks later must not send old mail unasked. A refusal that may pass has `attempts` 0, one for good (wrong address) has 1 and reads "Permanent" (`pg_mail_refused_state()`, `pg_mail_failed_permanently()`).
- Old rows are swept there too (`pg_mail_queue_sweep()`): the queue's run, which sweeps otherwise, may never run on such a site.
- An `email()` call without `queue` keeps nothing: its sender reads the answer on the screen.

## What does email() answer, and what is keep_refused?
- Left out: kept, answer `false`. The message did not go, and a screen (returns, refund as store credit) says so with the server's reason.
- `'handed'`: kept, answer `true`, as queueing does. For a caller that would send again or undo its record on false: a flow's e-mail box (it can retry; read from its source `flow:<id>` by `pg_mail_refused_mode()`), the satisfaction survey, a mailbox's automatic answer, the overdue reminder to a customer.
- `false`: nothing kept. For a caller whose own waiting record or whose person sends again: application decisions, the approval link to an outside guest, the overdue digest when nothing else told of the documents.
- Back in stock and a freed event place ask for no queue while no job runs and give their claim back, so they keep no row.
- A new caller that sends again on `false` must set one of the two, or the message can go twice.

## How is the bell told?
- `pg_mail_refused_tell()`: the same `mail_failed` notice as the queue's (`mail-queue-permanent-errors.md`), under a `GET_LOCK`. One more message joins the newest notice (`pg_mail_refused_fold()`), which becomes the count: for a day while nobody opened it, for its first hour once somebody did. So a burst is one notice and a long outage tells once an hour at most.
- An invoice's automatic e-mail has a `mail_failed` notice of its own (`order_total` `erp_invoice`) that this one never joins: `docs/memory/erp/erp-mail-failed-bell.md`.
- It shows recipient, subject and reason to managers and above, never the body.

## When is the "Email delivery failed" notice not sent?
- When no connection to the site's own SMTP server could be made: it would wait on that server again and fail again (#18249). `pg_mail_notice_server_silent()`: a campaign server or a mailbox's own server being down does not stop it, unless it is the system's host. A server that answered and refused still gets the notice.

## Why did #18250 need no change of the consent log?
- The confirmation mail of a double opt-in form, and that of a new address (`pg_eap_request()`), carries `resend_ref` in its properties. Asked again within the day, `pg_mail_refused_again()` tries the kept mail again instead of doing nothing: the pending row stays true and the address still gets one mail. A sent one, one on its way and one refused for good are left alone.

Test: `tests/mail_refused_kept_test.php`.

Related: docs/memory/core/mail-queue-outcome.md, docs/memory/core/mail-single-server-down-hunt.md, docs/memory/core/form-double-opt-in.md
