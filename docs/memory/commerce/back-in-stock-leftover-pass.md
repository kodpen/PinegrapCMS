---
name: back-in-stock-leftover-pass
description: Back-in-stock rows left waiting on a product that is back (past one announcement's limit, mail failed): the send plan per source, the general job's pass, the limit without the job (#15090)
module: stock_notify
---

## How many notices does one pass send?
- `pg_stock_notify_send_plan($from, $job_alive)` (pure). Stock change (product screens, barcode, bulk edit, API, cancel): with the mail job running (`pg_mail_job_alive()`) 500 rows to the queue (`PG_STOCK_NOTIFY_SEND_QUEUED`, `'queue' => 'wait'`: none leaves in the request); without it 10 sent in the request (`PG_STOCK_NOTIFY_SEND_INLINE`).
- Sale (`checkout`, `local_sale`, `pg_stock_notify_heard_sale()`): 500 rows to the queue while the mail job runs; without it nothing, and no query is made. A sale never sends mail in the request: no checkout waits on somebody else's mail.
- General job pass: always to the queue, 500 rows a run.

## What sends the rows left waiting?
- `pg_stock_notify_send_waiting()` in `job.php`, every run, after the daily trim. `pg_stock_notify_pass_products_sql()` lists products with waiting rows (`product_id > 0`, `calendar_event_id = 0`, `sent_at = 0`) that are enabled and in stock or untracked, oldest request first.
- `pg_stock_notify_pass_run()` reads each product again and skips one sold out since the list was read; the run stops at 500 rows in all. Rows are claimed before the mail, as on every send, so a sale announced meanwhile never mails a row twice.
- Rows past the limit, and rows put back when their mail failed (`pg_stock_notify_unclaim()`), are sent by the next run.

## What is the limit on a site whose general job does not run?
- No pass runs. One stock change sends at most 10 notices in the request; the rest wait for the product's next stock change that is not a sale (a product screen save, barcode, bulk edit, the API, a cancelled order). Sales send nothing there. Rows still waiting after a year are trimmed (`PG_STOCK_NOTIFY_KEEP_WAITING`).
- A site that runs only `mail_job.php` counts as running the mail job: changes and sales queue, but no pass runs.

## Why?
- Architect (2026-12-12): channel request 1102, options 1 + 2 of #15090; the inline cap of 10 stays. Symptom fixed: after a restock, rows past the first batch or with a failed mail waited until staff changed the product's stock by hand, because sales were never heard.

## And in maintenance mode?
- No row is claimed, by the listener or this pass; the first pass after sends them, and the event dates freed meanwhile (`platform/maintenance-mode-jobs-wait-parts.md`, #17082).
