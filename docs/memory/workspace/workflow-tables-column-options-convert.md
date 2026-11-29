---
name: workflow-tables-column-options-convert
description: Column options that drop a time or decimals (time of day unticked, fewer Number decimals, money decimals) run the type change and list the cells
---

## Which option changes convert the cells?
- `ws_wtable_options_convert_cells()` in `ws_wtable_column_update()` (the Columns drawer's column form and `PATCH` of a column): money at other decimals (`workflow-tables-numbers.md`), a Date column with "With the time of day" unticked, a Number column with its Decimals lowered.
- Each runs `ws_wtable_column_retype()` to the same type first; `ws_wtable_retype_is_change()` counts them as a change, so `POST …/columns/{id}/type` takes them too. Gaining a time or decimals converts nothing.

## What is refused?
- A cell with a time other than 00:00 is `time_lost` (midnight is kept as the date alone); a figure the fewer decimals would round is `decimals_lost`. The save is refused `cells_not_converted` and the cells are listed under the column, as for Change type (`workflow-tables-column-type.md`).

## Why?
- Symptom before the fix of issue #12368: the untick or the lower decimals were saved alone; cells kept `20.11.2026 14:30` or `12.345`, and the row's next save dropped the time (the row drawer shows the date only) or rounded to `12` (`ws_wtable_cell_check()`), without a word.

## And the key column?
- A key Number column lowers its decimals this way: its type stays and only unchanged figures pass, so the key stays filled and unique. `key_column` refuses only another type; options sent without the key keep it.

## Tests
- `test_workspace_wtable_retype_time_and_decimals_dropped` in `tests/workspace_wtable_retype_test.php`.
