---
name: senders-wait-for-database
description: Senders that mark a row after an outside answer wait for a restarted database first (campaigns, push, webhooks, chat, İYS, accountant, overdue reminders); which do not, how to drive it (#18184)
module: site_push, notify_channels
---

## What went wrong?
- A mail server, push service or webhook receiver takes seconds to answer. A database restarted meanwhile left the row unmarked, and the next run sent the same thing again: a campaign mail came twice.

## Which senders wait now?
- `pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20)` stands between the answer and the first write in:
- `email_campaign_job.php`, both ways of sending, and `send_email_campaign.php` (the campaign's "Send now" window).
- `pg_site_push_queue_run()` (visitor notifications), after each group of pushes; `pg_push_send_to_subscription()` (staff devices), after each device.
- `pg_shipment_label_open()`, after the label service's answer (`commerce/shipment-label-asked-row.md`).
- `api_webhook_deliver()` and `pg_notify_deliver()` (chat targets).
- `pg_iys_push()`, after each consent, before its cursor is saved.
- `erp_accountant_send()`: the monthly run sends while `sent_at` is 0.
- `erp_overdue_notify_customers()`, after each customer's reminder, and the digest in `erp_overdue_send()` (`includes/erp/notify.php`): `email()` with `queue` sends at once when no mail job runs. The run's claim is a row of `cron_runs`, so it outlives the reconnect.
- `ws_ai_http()`, after each chat call of Pinegrap AI or a model assistant: a slow answer was lost with the idle connection, and a flow's box asked again for hours (`workspace/workspace-flows-ai-box-tries.md`). The run holds a file lock beside the named one, which dies with the connection (`workspace/assistant-that-answers.md`).
- The mail queue, the membership warning and the payment drivers waited before (`database-briefly-unreachable-hunt.md`).

## What about the campaign job's table lock?
- Without the retry columns the job sends under `LOCK TABLES`. The lock is gone with the old connection, so the only write after the wait is the mark; the next recipient gets a new lock and is read again before it is mailed.

## Which senders do not wait, and why?
- SMS and WhatsApp queues: a row cut while sending becomes "uncertain" and is never sent again by itself. Only the recorded outcome is lost.
- Stock notices and Workspace reminders claim first and write nothing after the send. `pg_iys_pull()` only reads: its page is applied again with the same result.
- Mails a person sends with a button (ERP invoice, quote, purchase order, reconciliation, form reply, Workspace mail with no mail job): nothing sends them again by itself, but the screen does not say that the mail left.

## How is a new sender written?
- Mark first when a lost message is better than a doubled one; otherwise send, wait, mark, with nothing else between. `tests/sender_waits_for_database_test.php` checks that the wait stands before the mark: add the new sender there.

## How is it driven?
- A fake SMTP or HTTP server that stops MariaDB when the message arrives, answers, and starts it again five seconds later; then a second run once the claims have run out. Count what the fake server received.
- Outgoing HTTP refuses loopback addresses: use a copy of the tree with `api_http_address_is_allowed()` opened.
