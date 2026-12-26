---
name: base-currency-move-copy
description: The copy a part of the base currency move takes of amounts staff may save while the job runs: config_text rows, compared as text, how a part names its tables, when it is taken and deleted
module: base_move_copy
---

## How does the job know that an amount is still in the old base?
- `pg_base_move_copy_take()` copies the amounts into `config_text` rows inside `pg_base_move_start()`, before the record is opened and the new base is written. No copy, no move: the start answers why. Architect (2026-12-23): no table for it.
- Equal to the copy: converted. Not equal: saved since, in the new base, untouched. Not in the copy: made since, untouched. A column an update added after the copy was taken counts as 0 in it. Values are compared as the text the column holds.
- Value by value, not row by row: a form posts every amount of its row back, so a saved row's date says nothing of the amounts nobody touched (a new name moves `products.timestamp` too).

## How does a part use it?
- It gives a list, table => description (keys in the head of `includes/fn/base_move_copy.php`): `key`, `by` for a key of two columns, `fixed`, `amounts`, `text`, `digest` (a long text kept as its MD5), `keep` (a function: what the copy holds of a row, null leaves it out), `read`, `from`, `where`, `touch`.
- `pg_base_move_copy_plan()` gives the next batch; the part's function says what a row gets (`was`, `set`, any other name => bool is counted). Past the last text (`n` above `of`) the part does its own last steps.
- `pg_base_move_copy_count()` counts the same rows for the question before a move.
- `offer_conditions` is found by its offer, as every save of an offer writes its rows anew: look at the writer before taking `id` as the key.

## How is it kept?
- Rows `base_currency_move_<part>_<number>`, JSON of one table each, under 60 KB, written and read one at a time. Every row planned twice is harmless: once converted it is not what the copy says.
- Deleted when the part is through, when the start fails or the move is given up, and when a new move begins (`pg_base_move_copy_drop()`).
- 50,000 products and 100,000 other amounts: 0.7 s, 111 texts, 3.7 MB, InnoDB and MyISAM (2026-12-23, sandbox).

## What can it not tell?
- An amount typed anew as the same number while the job runs (24.00 dollars saved as 24.00 euros) reads as untouched and is converted.
- A form opened before its row was converted and saved after posts the old number back.

Tests: `tests/base_move_catalogue_test.php`.

Related: docs/memory/commerce/base-currency-move-parts.md, docs/memory/commerce/base-currency-move-catalogue-job.md
