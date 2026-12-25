---
name: workspace-data-grid-hunt
description: Bug hunt of a Data table's grid (2026-11-29): workspace_wtables.php, the store wtables.php, the grid and bar screens, workspace_wtable_grid.js; what it fixed, the issues it opened, what read clean
---

## What was the area?
- Given by the architect for the night of 2026-11-29 (area 7, a hunt round (`bug-hunt.md`)): a Data table's grid.
- Files read: `workspace_wtables.php`, `includes/workspace/wtables.php`, `includes/workspace/wtable_screen_grid.php`, `includes/workspace/wtable_screen_bar.php`, `assets/js/workspace_wtable_grid.js`.
- Read beside them for what the grid calls: `wtable_screen.php` (cell to and from form, refusal texts), `wtable_rows.php` (`ws_wtable_row_update_check()`), `wtable_query.php` (the query bar, `ws_wtable_query_from_get()`).

## What did it fix? (PR #12362)
- A date or date-and-time cell typed in part in the grid (only the day, say) was saved empty: the browser gives such a field the value '', and leaving it sent that. Now `incomplete()` in `workspace_wtable_grid.js` holds it back with "Write a date." under the field, as a refusal.
- Save or Delete in the row drawer, Delete in a row's "⋯" menu, and a column's Move left/right or Delete from its head went back to the first page with no filter, sort or totals switch. The forms now post `wt_back` (the page's query) and `ws_wtable_grid_back_qs()` reads it again into the address they go back to.

## Which issues did it open?
- #12368: unticking "With the time of day" on a Date column, or lowering a Number column's Decimals, keeps the old cells until the next row save drops the time or rounds the figure; the fix lies in `wtable_retype.php`.

## What read clean?
- Rights: `row_cell` reaches the store through `ws_wtable_row_update()`, which checks write access before the revision, so a person who does not read the table gets no row back on `changed_meanwhile`.
- The grid's columns: the totals rows and the head have as many cells as each row, for writers and readers.
- Column moves renumber 1..n under a lock; row deletes close the positions, so Move up/down at the ends are right.
- Refused cells, Escape, Tab past the last cell, the 400 ms wait before a row opens, and a save on its way before the row drawer opens.
- A status cell whose choice was removed (before `choices_held`, `workflow-table-year-hunt.md`) reads as none in the grid and the drawer alike; leaving it in the grid empties it as a drawer save does (no fault of the grid).
