---
name: workflow-tables-totals
description: The totals lines under a Data table's grid (Sum, Average, Smallest, Largest): Rows shown or All rows, how they follow a cell saved in the grid (#17801), what a save reads
---

## What are the totals lines?
- A `tfoot` of four lines (Sum, Average, Smallest, Largest) under each number, money and formula column (`ws_wtable_rows_totals()`), shown when the page has rows. Money in the column's decimals and currency, its average already a rounded minor unit.
- A switch: "Rows shown" (default, the page) or "All rows" / "All matching rows" (`totals=all`, every row the query keeps, which reads the whole table).
- `ws_wtable_grid_totals_html()` (`wtable_screen_grid.php`) draws them for the page and for the answer of a saved cell. The Board, Calendar and Gallery views draw none.

## How do they follow a cell saved in the grid?
- The `row_cell` post carries `shown` (the ids of the rows on the screen, at most 100) and `wt_back` (the page's query) when the grid has a `tfoot`; the answer's `totals` replaces it. `ws_wtable_grid_saved_totals()` works them out after the write, also for `changed_meanwhile`; a refused cell answers none.
- Before #17801 they kept the old figures until the page was loaded again, while the row's formula cell was right.
- A row the save takes out of the filter stays on the screen until the next load, and in the totals as long (`ws_wtable_grid_total_rows()`).
- One cell is saved at a time, so no older answer draws over a newer one.
- `row_cell` is the only change of rows in the grid without a page load: a row added, deleted, moved or saved in the drawer loads the page. The grid has no paste, fill or undo, and hears of another person's change only as `changed_meanwhile`.

## What does a save read for them?
- "Rows shown": the shown rows by id (`ws_wtable_rows_by_id()`), one query. "All rows": every row, as the page's load does (at most 5,000).

## What pins it?
- `tests/workspace_wtable_grid_test.php`.
