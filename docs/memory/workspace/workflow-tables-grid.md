---
name: workflow-tables-grid
description: A Data table's cells changed in the grid (workspace_wtables.php?id=N, DM3): double click, Enter or F2, the row_cell action, refusals under the cell, changed_meanwhile, workspace_wtable_grid.js
---

## Which cells change in the grid?
- For a person who may write the table, a cell of a text, number, money, date (with or without time), checkbox, status, person or record link column (the last two a search dropdown, `workflow-tables-pickers.md`): `ws_wtable_grid_cell_editor()` marks its `td` with `data-ws-wt-edit` (the field) and `data-ws-wt-value` (the drawer's form value, `ws_wtable_screen_cell_to_form()`).
- A text holding a line break, and formula, lookup, rollup, row link and list cells open the row drawer instead: one line of the grid would lose a break, and those fields are worked out or take a list.
- Every cell of a writer's row carries `data-ws-wt-col` and `tabindex="-1"`; the row carries `data-ws-wt-row` and `data-ws-wt-revision`. A reader's grid has none of them (`ws_wtable_grid_row_cells()`).

## How is a cell opened and saved?
- A double click (the second click of a pair), Enter or F2 on the cell turns it into its field: a one-line text box, a native date or datetime-local box, a check box, or a select of the status choices with "(none)".
- Enter or leaving the field saves; Escape gives it up; Tab and Shift+Tab save and open the next or previous changeable cell of the grid. An unchanged value (spaces around it not counted) sends nothing.
- One cell a post: `wt_action=row_cell` with `wt_column`, `wt_row`, `revision`, `value`. `ws_wtable_grid_cell_change()` reads it as the row drawer reads its field (`ws_wtable_screen_cell_from_form()`) and the store writes it (`ws_wtable_row_update()`): rights, limits and key checks are the store's.
- The JSON answer: `ok`, `error`, `message`; when saved or changed meanwhile also `revision` and `cells`, the row's cells as drawn now (a formula or lookup may follow the cell), which replace the row's `td`s, and `totals`, the lines under the grid (`workflow-tables-totals.md`).

## What does a refusal show?
- The typed value stays in its field, marked invalid, the reason under it in the store's words (`ws_wtable_grid_cell_refusal_text()`: the cell's own code, else the refusal as a whole). The same value left again is not sent again; Escape puts the cell back.
- Another cell of the row written meanwhile is no refusal: the typed cell is laid over the row as it is now (`ws_wtable_grid_row_save()`, the posted `was`; [[football-tournament-hunt]]). `changed_meanwhile` is left for the same cell changed by both: the row is drawn as it is now, the store's sentence under the cell.
- A date or date-and-time field the browser cannot read (typed in part; its value is then '') is not sent: "Write a date." stands under it as a refusal (`incomplete()`, PR #12362). Before, leaving it emptied the cell.
- Saves and refusals are read aloud from a polite live region under the grid.

## How do the pointer and the keyboard reach a row?
- A single click on a changeable cell waits 400 ms for a second click before it opens the row drawer; any other cell opens it at once, as does the row's number. A row with a refused field open does not navigate away.
- The arrow keys move between cells; ArrowDown or ArrowRight from the grid's box or a row's number enters the cells.

## Where does a post from the grid go back to?
- Save and Delete of the row drawer, Delete of a row's "⋯" menu, and a column's Move left/right and Delete from its head post `wt_back`, the page's query (conditions, sort, totals switch, `from` or `after`/`after_id`); `ws_wtable_grid_back_qs()` reads it again and the screen goes back to that page (PR #12362). Before, they went to the first page with no filter. A row move carried its page already.

## Where is it?
- `assets/js/workspace_wtable_grid.js`, its own bundle `workspace_wtable_grid.min.js`, printed with its settings (`ws_wtable_grid_script_config()`, `#ws-wt-grid-config`) for a writer of a table with columns.
- Tests: `tests/workspace_wtable_grid_test.php` (the PHP parts) and `tests/workspace_wtable_grid_js_test.php` (sameValue, step, incomplete in Node).
