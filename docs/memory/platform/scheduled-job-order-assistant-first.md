---
name: scheduled-job-order-assistant-first
description: The order inside a tick of job.php while work of an assistant waits: the requests, then a job that sends mail or notices, then the job due longest; the limits against starving, measured times
module: cron
---

## In which order does a tick work?
- Owner (2026-12-28): among the scheduled jobs waiting work of an assistant comes first and may make the others late; the jobs that send notifications and e-mails come next; the rest keep their order (due longest).
- `job.php` after its own parts: `ws_requests_carry_first()` (the Site keeper's ready boxes, then the open requests), then `pg_cron_dispatch_next()`. Still one job a tick.
- A sender goes ahead only in a tick that carried a request further (`ws_requests_carry()`), the campaign job only with a message to send (`pg_cron_campaign_waits()`). An open request nobody works on changes nothing.
- The mail queue, device notifications, webhooks, text messages and task reminders are parts of `job.php` itself: worked on in every tick, before all this.

## Which jobs count as sending?
- Those with `'sends' => true` in `pg_cron_jobs()`; `tests/cron_order_test.php` names them in full. A new job that sends to people gets the flag.
- Accountant pack is built once a month, so it waits while Repeating invoices or Repeating expenses is due (`'after'`, a day at most): a repeat of the month's last days would be left out of it for good.

## Why does nothing starve?
- Architect (2026-12-28): no call is saved for a sending job. Where the tick fits both, both go; where it does not, the assistant keeps the tick and the job waits three ticks at most.
- A tick whose calls left less than a third of its time (`WS_CARRY_ROOM`) hands out no job: one the server cuts off keeps its lane locked for up to an hour (`scheduled-job-light-budgets.md`).
- One count for both, `config_text` row `cron_order`: ticks in a row in which the job due longest had no turn, a sender ahead of it included. At three (`PG_CRON_ORDER_MOST`) it goes first and the requests after it.
- Exception to the owner's order for a cron each hour with long calls: a job half a day late (`PG_CRON_ORDER_LATE`) goes first in two ticks of three (`PG_CRON_ORDER_LATE_ROW`; the count stands below nought). By the ticks alone daily jobs came 100 hours late, with every second tick 50 to 53.
- The count is written before the first call, so a killed tick counts.
- After the calls the job gets the old PHP time limit back.

## How late does a job come at most?
- Reckoned over four weeks, every job of the catalogue on, a request open in every tick (`test_cron_order_weeks_of_the_catalogue`); hours, the accountant's pack in brackets:

| Cron | no assistant | short calls | calls that use up the tick |
|---|---|---|---|
| 5 min | 0.8 | 3.6 | 5 (8) |
| 15 min | 3.4 | 12.2 | 13 (15.7) |
| 1 hour | 19.9 (23.4) | 25 | 35, up to 38 by the start |

- A job that never ran counts as half a day late (`pg_cron_overdue()`): it is always the one due longest. Cron each hour, long calls: ERP just switched on, all its jobs ran after 9 h, none over 33 late; all jobs new 39 and 41 (before: 107 and 105).

## What was measured?
- All with a stand-in for the assistant, `job.php` from the command line, nine jobs due. (confirmed 1, 2026-12-28)
- No limit, 8 calls of 8 s: the run ends in one tick of 68 s, a mail job goes out at the end of that tick.
- PHP ended after 30 s, 8 calls of 8 s: two calls a tick, the run ends in its four ticks (15 minutes with cron each 5, 3 hours with each hour). A tick hands out a job where a third is left, by seconds: with cron each 5 minutes in three of the four, with each hour in the fourth alone.
- Calls of 14 s: one call a tick, a job in every tick.
- Calls of 20 s: no job in three ticks, one in the fourth; with the due job 13 hours late, in two of three.
- A process killed after 12 s with calls of 20 s: the job goes out in the second tick; the request is given up after three tries.

Test: `tests/cron_order_test.php`.
Related: docs/memory/workspace/assistant-requests-carried-on.md
