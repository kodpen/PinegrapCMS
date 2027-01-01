---
name: base-currency-move-settings-job
description: The settings' part of the base currency move (BC5b, #18782): its tables and texts, the copy of config and config_text, what reads or waits meanwhile, the rate history, what is open
module: base_move_settings, base_move_copy
---

## How is it done?
- Rule: `base-currency-move-settings.md`. A setting with a row of its own is in `pg_base_move_settings_tables()`, a column of `config` in `pg_base_move_settings_config()`, a `config_text` value in `pg_base_move_settings_texts()`: a new setting with an amount of the base is added there. An old amount is told by the copy (`base-currency-move-copy.md`).
- An amount inside JSON is found by its kind in `pg_base_move_settings_walk()`: a form's fee bounds, "Total spent" also in a nested set, a scheduled action's Sales today, Amount overdue and the money fields of a record, a goal of Revenue or Average order value. The copy holds the amounts, not the text; an amount that is not in it was typed since and stays.
- `config` and `config_text` have no numbered key: a write with `key` '' (`pg_base_move_write_query()`), and a copy of their own beside them, `base_currency_move_settings_<name>`.
- Typed in whole units, whole again: the two e-Fatura thresholds, the smallest order invoiced on its own, the payment notice's bound, goals (at most `PG_BASE_MOVE_GOAL_MAX`, the dashboard's own top).
- It runs after `catalogue` and before `orders` and `erp`: a marketplace's price floor, which waits for `erp`, reads the cost rates.

## Who reads a setting before it is converted?
- Minimum order, referral programme and reward points are converted when read (`pg_base_move_settings_copy()`), but only while they are what the copy says. Before, one saved during the move was read times the rate.
- `pg_base_move_waits()`: a dynamic group's pass waits for `orders` ("Total spent" adds orders up); a scheduled action or a flow's condition on an amount does not hold until `erp`, with its reason.
- The others are read as they are until the part ends: a sale held until `settings` meets none of them ([[base-currency-move-sale-held]]).

## How is the rate history read?
- `pg_currency_rate()`: when the old base of the last move has a later day than the new base's own rows, both currencies' rates of that day are divided. No row is written. The dashboard's exchange rate chart reads the rows itself and starts anew.

## What is left open?
- A text of over about 12 KB (a long quote template or dashboard layout) does not fit the move's record: it stays and the Site Log says how many.
- A base from before the last move is not looked for in the history.

## How was it tried?
- 6,000 accounts, 100,000 visits, 20,000 statistics rows, 3,400 texts; rates 0.8, 41.375, 0.02417, InnoDB and MyISAM, two runs at once killed up to 16 times, about 1,900 saves meanwhile: every amount once. 50,000 products, 100,000 accounts and 1.5 million visits: the whole copy in 0.7 s (2026-12-23, sandbox).

Tests: `tests/base_move_settings_test.php`.

Related: docs/memory/commerce/base-currency-move-sums-told.md, docs/memory/commerce/base-currency-move-copy.md, docs/memory/commerce/base-currency-move-parts.md
