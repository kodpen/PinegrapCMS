---
name: bug-hunt-areas-wtable-rollup-lookup
description: Bug hunt of workflow table rollup, lookup and row link columns (2026-12-08): the lookup of a rollup and the deleted linked table fixed, what read clean, what was left
---

## What was read?
- `includes/workspace/wtable_rollup.php`, `wtable_lookup.php`, `wtable_links.php`, their tests, the twins in `workspace_flow.js` (`rowWriteColumns()`, `rowQueryColumns()`); read only: `wtables.php` (options check, column create and change checks), `wtable_rows.php` (row delete), `wtable_where.php` (totals, conditions), `wtable_screen.php` (cell text, the `pick` of the column form), the callers in `workspace_wtables.php`, `flow_row_get.php`, `flow_rows_get.php`.
- `wtable_import.php` and `api_wtables.php` were held by PR #14322 and not read for faults.

## What was fixed?
- A lookup could be made of a rollup column of the linked table (it was offered under "Column of the linked row") and its cells were always empty: the linked rows are read with their formulas only. `ws_wtable_lookup_shows()` now refuses `rollup` too (`workspace/workflow-tables-lookup.md`).
- Every row link into a deleted table (in Deleted tables) showed "A row of a table you do not read", to its owner too, though memory says those links read as empty: `ws_wtable()` gives no deleted table, so the reader check failed. `ws_wtable_link_texts()` now gives that text only while the table is there (`ws_wtable_link_unread_texts()`).

## What read clean?
- The rollup options check, the grouping by `link`, a count of no row 0 and a sum of no value empty, money in minor units, conditions on a deleted column (no row meets them), the `ws_refs` read of the linking rows and its fallback, the link clear on a row delete with its revision tries, the link check on a write, the lookup fill of formulas, the column form's `table:link:column` choice.

## What was left, and why?
- A rollup whose other table was deleted, and a lookup through a link into one, are labelled "A table you do not read" on the columns card; the cells are empty as decided. Wording only, left.
- During the `ws_refs` backfill of older rows (5 seconds a run) a rollup may count fewer rows until the backfill ends; it ends on its own.
