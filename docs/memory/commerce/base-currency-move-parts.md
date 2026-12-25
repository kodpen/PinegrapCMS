---
name: base-currency-move-parts
description: How a part joins the base currency move (BC3 balances, BC4 ERP, BC5 catalogue): its name in the list, the three functions of its module, what a planned write is, batch size, the rounding rule
module: base_move
---

## How is a part added?
- Its name in `pg_base_move_parts()` (the order they run in) and a module `base_move_<name>.php` with three functions:
  - `pg_base_move_<name>_start($move)`: the first place, read when the move is opened (an upper id, so later rows are left out; for rows staff may save meanwhile a copy of the amounts, `base-currency-move-copy.md`). A text refuses the move with it, null with "Query failed."
  - `pg_base_move_<name>_plan($move, $place, $again, $limit)`: `writes` (each `table`, `ids`, `was`, `set`; `key` when the key column is not `id`, '' with `ids` `array(0)` for a row found by `where` alone or the only one of its table; `where`, columns the rows are found by beside the key, for a key of two columns), `place`, `done`, `counts`; null when a read failed. It writes nothing. `$place` is `array()` for a part that joined after the move was opened.
  - `pg_base_move_<name>_log($move, $counts)`: its Site Log line, in `pg_log_lang()`.
- A write may name its part in `extra`: `pg_base_move_<name>_extra($move, $write)` answers `column`, `token`, `text` (a line added in the same UPDATE, only to a row without the token) and `lock` (the row is written under the named lock `<lock><id>`, or tried again).
- `$again` holds ids without their table: a part with several tables leaves one only after a batch that read nothing.
- Balances run first, then `catalogue`, as new sales are to wait for it (architect, 2026-12-23), then `settings`, `orders`, `erp` and `sums`. A part must not read what a later one writes: say so where it has to (`base-currency-move-catalogue-job.md`).
- What has to wait for a part asks `pg_base_move_waits('<part>')`; the pure measure is `pg_base_move_part_open($move, '<part>')`.
- A batch must fit 65,535 bytes of JSON: `PG_BASE_MOVE_BATCH` is 300 rows; rows with the same values share one write. A part whose rows have values of their own cuts the batch by its JSON (`pg_base_move_erp_writes()`).
- An amount goes through `pg_base_move_amount($minor, $rate, $code)`: `round()`, whole units of a currency without decimals, never 0 from an amount that was not. A total is added up from its converted rows.

## What must a part not do?
- Write in its plan: a killed run would write twice. A line in a record's own history belongs to the same write (`extra`), not to an insert.
- Read the base from `BASE_CURRENCY_CODE`: take `$move['old']` and `$move['new']`.
- Ask today's rate for an amount: `$move['rate']` is the one rate of the move.

Tests: `tests/base_move_test.php` (`test_base_move_amount`, `test_base_move_changed_row_is_planned_again`, `test_base_move_parts_in_order`).

Related: docs/memory/commerce/base-currency-move-job.md, docs/memory/commerce/base-currency-move-orders.md
