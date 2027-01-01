---
name: december-on-mysql-hunt
description: Bug hunt of the features of December 2026 on MySQL 8.4 and 5.7 instead of MariaDB (2027-01-01): what was fixed, what ran the same on all three, how three servers are compared, what was left
---

## Does what December added work on MySQL?
- On 8.4 yes, but for one address. On 5.7 four queries were refused, so View Orders, View Order, Pick waves and a channel with an open read receipt ended in "Query failed.".

## What was fixed?
- View Orders, View Order (ERP on), Pick waves and its API list, a channel's page in the API and its "clear", and the queue of translated pictures on 5.7: a subquery named an outer table in an ON (`sql-outer-name-in-on.md`).
- Accounting › Accountant with a day that is not in the calendar in its address (`from=2026-02-31`): MySQL 8 refuses to compare a DATE column with it (`date-column-empty-comparison.md`).
- The lock of an application's tool call for a job passed 64 letters where the database's name has more than some 45.

## What was run, and the same everywhere?
- MySQL 8.4.13 and 5.7.44 in their default mode, MariaDB 10.11.20, PHP 8.6, `tools/showcase/seed.php`, every module switched on by hand: with the ERP off its screens only say so, and the fault of View Orders does not show.
- About 3,150 panel and site addresses on 8.4 and 5.7, then one database copied to all three: 1,295 API reads and 2,452 addresses answered alike but for rows with the same sort value.
- The API's writing routes with made-up bodies; one invoice for four orders, its return, two receipts; an order cancelled and restored; makes and an undo; quote, expense, stock count, waybill, recurring invoice; a counter sale.
- A purchase to the receipt with and without a billing page; a subscription paused, resumed, cancelled; the 54 flow templates started; personal data export and erasure; `job.php --now`.

## What read clean in the sweep?
- No window function, CTE or JSON function in SQL; no UPDATE or DELETE that reads its own table; no alias in a single-table DELETE; no information_schema column read in lower case.
- `GROUP_CONCAT()` is cut at 1,024 bytes on MySQL: what is left of it lists ids or the choices of one field.

## How are failed queries found?
- `performance_schema.events_statements_summary_by_digest` with `sum_errors > 0` holds them all; the server's log only has those that end a request, `events_statements_history_long` only the last 10,000. Syntax errors: `events_errors_summary_by_user_by_error` (8 only).
- Three sites are compared at one address: each server in a network namespace of its own, with the same `data/config.php`, `data/files` and `data/layouts`.

## What was not tried?
- Speed on a large shop. Refunds through a payment service, subscriptions, the assistant box and MySQL 8.0 followed: docs/memory/platform/money-and-new-year-on-mysql-hunt.md.

Related: docs/memory/platform/mysql-updated-site-trial.md, docs/memory/data/sql-mysql8-reserved-words.md
