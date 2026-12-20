---
name: maintenance-mode-jobs-wait-parts
description: How each waiting part holds while maintenance mode is on (SMS, push, WhatsApp marketing rows, store-credit notices, back-in-stock and event waiting list, volunteer calls) and goes after it
module: cron
---

## SMS and visitor push?
- A due SMS campaign stays `ready`; queued marketing rows stay queued with their 6-hour expiry: a row expired meanwhile is not sent. Visitor push rows keep their one-day TTL the same way.

## WhatsApp?
- `pg_whatsapp_queue_run()` picks through `pg_whatsapp_queue_due_condition(!pg_cron_waits('whatsapp_marketing'))`, the template joined: a row queued as MARKETING, a template Meta moved to MARKETING, an offer key or a template with an offer stays queued with its own expiry. Service rows and answers (kind `reply`) go (#17082).

## Store credit expiring notices?
- `pg_credit_mails_run()` neither claims nor moves `credit_mails_at` while `store_credit_notice` waits; ended cards are still closed. The first pass after reads the notices whose moment fell meanwhile: `pg_credit_mail_window_start()` looks back at most the 14-day notice period (two days before #17082).

## Back-in-stock notices?
- `pg_stock_notify_send()` (the inventory.changed listener) and the general job's `pg_stock_notify_send_waiting()` claim no row while `stock_notify` waits. Afterwards the job pass sends the rows of products in stock (`pg_stock_notify_pass_products_sql()`).
- Event waiting list: `pg_stock_notify_event_freed()` mails nobody and keeps the freed dates in config_text `stock_notify_event_held` (`pg_stock_notify_event_hold()`, written over the value read, at most 500 dates). The first job pass after empties it over the value read and mails them (`pg_stock_notify_event_held_run()`); a date full again sends nothing. No schema change.

## Volunteer calls?
- `pg_volunteer_job_run()` asks once: the unfilled-shift call and the day-before reminder wait, nothing is marked. The first run after, inside 09:00-20:00, sends them for shifts still to come; a shift that started meanwhile gets neither. The waiting list and document notices keep running; the board's call button is a staff action and still calls.

## Tests?
- `tests/cron_maintenance_wait_test.php`.

Related: docs/memory/platform/maintenance-mode-jobs-wait.md
