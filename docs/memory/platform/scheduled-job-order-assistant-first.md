---
name: scheduled-job-order-assistant-first
description: The order inside a tick of job.php while work of an assistant waits: the requests, then a job that sends mail or notices, then the job due longest; the limits against starving, measured times
module: cron
---

## In which order does a tick work?
- Owner (2026-12-28): among the scheduled jobs waiting work of an assistant comes first and may make the others late; the jobs that send notifications and e-mails come next; the rest keep their order (due longest).
- `job.php` after its own parts: `ws_requests_carry_first()` (the Site keeper's ready boxes, then the open requests), then `pg_cron_dispatch_next()` with `$senders_first`. Still one job a tick.
- No request of the site's own assistants open, maintenance mode, a demonstration or an update under way: the order is due longest alone, as before.
- The mail queue, device notifications, webhooks, text messages and task reminders are parts of `job.php` itself: worked on in every tick, before all this.

## Which jobs count as sending?
- Those with `'sends' => true` in `pg_cron_jobs()`: Email Campaigns, Recurring payments, Memberships, Overdue receivable reminders, Accountant pack, Low stock and quote notices, Return refund reminders, Shipment Tracking (it announces the arrival to the customer).
- A new job that sends to people gets the flag; `tests/cron_order_test.php` names the list in full.

## Why does nothing starve?
- Architect (2026-12-28): no call is saved for a sending job. Where the tick fits both, both go; where it does not, the assistant keeps the tick and the job waits three ticks at most.
- A tick whose calls left less than a third of its time (`WS_CARRY_ROOM`) hands out no job: one the server cuts off keeps its lane locked for up to an hour (`scheduled-job-light-budgets.md`). Three such ticks in a row at most (`PG_CRON_ORDER_MOST`): in the next the job goes first and the requests after it. The count is written before the first call, so a killed tick counts.
- A sender goes before a job due longer three times in a row at most (the same constant): the campaign job is due every five minutes and would win every tick of a site with a five-minute cron.
- Both counts: `config_text` row `cron_order` ("left out, sent"), read anew each time, as another tick may change it during a call.
- With cron each minute and no time limit nobody waits: the second tick finds the assistant's lock held and hands out its job (tried: in 1 s, while the first was calling).

## What was measured?
- All with a stand-in for the assistant, `job.php` from the command line, nine jobs due. (confirmed 1, 2026-12-28)
- No limit, 8 calls of 8 s: the run ends in one tick of 68 s, a mail job goes out at the end of that tick.
- PHP ended after 30 s, 8 calls of 8 s: two calls a tick, the run ends in its four ticks (15 minutes with cron each 5, 3 hours with each hour). A tick hands out a job where a third is left, by seconds: with cron each 5 minutes in three of the four, with each hour in the fourth alone.
- Calls of 14 s: one call a tick, a job in every tick.
- Calls of 20 s: no job in three ticks, one in the fourth: 15 minutes with cron each 5, 3 hours with each hour. That is the longest a due job waits for the assistant.
- A process killed after 12 s with calls of 20 s: the job goes out in the second tick; the request is given up after three tries.

Test: `tests/cron_order_test.php`.
Related: docs/memory/workspace/assistant-requests-carried-on.md
