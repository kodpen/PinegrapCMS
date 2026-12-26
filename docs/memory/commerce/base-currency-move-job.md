---
name: base-currency-move-job
description: The job that moves a shop to another base currency (BC2, #18273): its config_text record, how it is started, why every row is written once on InnoDB and MyISAM, refusals
module: base_move
---

## What is it?
- `includes/fn/base_move.php`: the frame. It carries the amounts recorded in the old base over to the new one, part by part, from the general job (`job.php`, part `base_move`, `PG_BASE_MOVE_SECONDS` = 10 of a tick).
- Only the answer "move" on the save of a changed base starts it: `base-currency-move-door.md`.
- Parts, in this order: `balances`, `catalogue`, `settings`, `orders`, `erp`, `sums`; their files: `base-currency-overview.md`. How to add one: `base-currency-move-parts.md`.

## How is a move started?
- `pg_base_move_save()` calls `pg_base_move_start()` before the new base is written, then `pg_store_currency_save()` with that currency as the base. `$rate` is the new base's `currencies.exchange_rate` before the save (units of the new base for one of the old), the one the save rebases every rate by: one rate for all records.
- It answers '' or why not: a move under way, the same or a missing code, a rate the column cannot keep (missing, 0, under 0.00000001, above 9,999,999,999), a database before the columns.
- The job waits until `currencies` says the new base. While it says the old one and nobody holds the save's lock, the save failed or was killed: the move is given up at once with a Site Log line (`pg_base_move_orphan_drop()`), after `PG_BASE_MOVE_UNWRITTEN` (600 s) in any case. Any other base stops the job with an error on System Status.

## What does the record hold?
- `config_text` has to be InnoDB: in MyISAM a killed run left accounts unconverted, so the door refuses then.
- `config_text` `base_currency_move`, JSON: `old`, `new`, `rate`, `at` (the moment), `places` (part => where it stands), `counts` of the part under way, `done` (part => its counts), `again`, `batch`, `turn`, `finished`. It stays after the end; the next one replaces it and keeps it in `earlier`; a move given up puts it back. A part may keep a copy of amounts beside it (`base-currency-move-copy.md`).
- Read it with `pg_base_move_read()`, not `pg_config_text()`: that one keeps the request's first reading.

## How is every row written once?
- `orders` may still be MyISAM on a shop over 250,000 orders (`data/table-engines-and-row-size.md`), so a transaction alone does not do it.
- A part only plans: writes with the old values (`was`) and the new ones (`set`), absolute, never `x = x * rate`. The frame first keeps the batch in the record, then makes the writes, each only to a row that still has the old values, then moves the place on (in one transaction where the engine has them). A run that finds a `batch` in the record makes what is missing.
- The record is replaced only while it holds what the run read (`pg_config_text_claim()`): of two runs at once one stops. One run works at a time (a named lock): two kept each other's card locks and never ended.
- A row another request changed between plan and write, or whose lock it holds, comes back to the part's next plan as `$again`; the part does not end before.

## When is a change of the base refused?
- While the record is open: `pg_base_move_save_refusal()`, asked by `pg_base_move_save()` (the API answers 409 `base_move_open`) and again inside `pg_store_currency_save()`. It also refuses another code for either currency and another rate for the old one; `pg_base_move_delete_refusal()` their delete. A changed code of the base currency is a change of the base too. The save that belongs to the move is let through.

## How was it tried?
- 300,578 orders, InnoDB and MyISAM, two runs at a time, killed twelve times: 10 to 13 s of work, no rate moved twice, counts right (2026-12-23, sandbox).
- Tests: `tests/base_move_test.php` kills a simulated run at every call it makes.

Related: docs/memory/commerce/base-currency-move-parts.md, docs/memory/commerce/base-currency-move-orders.md, docs/memory/commerce/currency-form-rules.md, docs/memory/platform/scheduled-job-resume.md
