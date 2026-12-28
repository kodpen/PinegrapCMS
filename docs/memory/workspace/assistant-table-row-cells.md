---
name: assistant-table-row-cells
description: The cells of a table row an assistant proposes (table_row): how a column and a value are written, what the card and the decision show, what the press writes, why a refusal is worded as it is
---

## How is a column named?
- By its name, in any letter case. Two columns of one name are read and written as `Name (column <id>)` (`ws_ai_wk_cell_names()`, `ws_record_ai_cells()`); the bare name is refused, since it would not say which.
- A column that is worked out (formula, lookup, rollup) takes no value.

## How is a value written?
- As it is read or as people write it: a status by its label or key, a number as 1234.56 or 1.234,56 (read by the import's `ws_wtable_import_number()`, whose file is loaded in the call), money in minor units, a person by user id, a record as its tag or `kind:id`, a row by its id (`ws_ai_wk_cell_sent()`).
- An empty text clears a cell. An empty cell is part of what is read, so it can be filled.

## What does the press write?
- Only the cells the change names (`ws_ai_wk_cells_taken()`): the rest of the row is neither compared nor sent. Before, every cell went to the store, so flows that wait for another column's change started, and a row that held a record link refused every change.
- The change is stale only when one of its own cells changed in the meantime.

## What do the card and the decision show?
- A line for each cell under its column's name, old and new value in words: a person's name, a status label, money with its currency, a date in the site's form, a record by its name for whoever may open it (`ws_ai_wk_cell_rows()`, `ws_ai_wk_cell_words()`). An older card that holds the whole row shows the changed cells alone.
- A new row's card names its table to whoever may open it, else by number (`ws_ai_wk_table_words()`).

## How is a refusal worded?
- It names the column and the reason, or the columns there are when none matches (`ws_ai_wk_answer_refusal()`). A table's columns are named only to who may change the table.

## What guards it?
- `tests/workspace_ai_table_row_cells_test.php` on `tests/helpers/table_row_change_run.php`. The bench lays out every function by itself, so a file nobody loads on a real request shows only on a sandbox: propose one change there.

Related: pinegrap-ai-workspace-writes-more.md, assistant-day-boards-tables-hunt.md
