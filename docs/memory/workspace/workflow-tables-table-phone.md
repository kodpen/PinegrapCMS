---
name: workflow-tables-table-phone
description: A Data table's page in the rounder look (RL9, #13362): the head under 576 px, round New row, the views and Filter line, the grid with no frame, the narrow "#" column, the totals lines
---

## What does a table's head show under 576 px?
- The tile, the name, the row count, "New row" as the round filled plus (40 px, its name in the label and tooltip), "⋯". The view switch and "Filter" stand as pills on a line of their own under the head, one row that scrolls sideways; the filter box opens under the whole line.
- `pg_wtable_head.js` (`placeSlot()`, query `(max-width: 575.98px)`) moves the slot between the head's holder (`.ws-wt-head-holder`) and `.ws-wt-head-line`, also when the width changes; the head's menu then holds no slot (its empty holder is hidden).
- 576-639 px keeps the shared head's phone shape (slot in "⋯"); from 640 px one line. The host `.ws-wt-head` carries `.pg-round`: pills and round icon buttons at every width.
- The page's name line "Data" (`pg_header_phone_name()`) is hidden under 576 px on a table's page (body class `ws-wt-table-page`): the trail "Data › name" and the head say it. The list keeps it.
- Rules: `ws_wtable_screen_head_style()` (`wtable_screen_bar.php`), printed with the head on a table's page only, kept out of `backend.src.css` (`workflow/large-file-growth-check.md`).

## How does the grid sit in its card?
- The rows card's body has no padding when it holds the grid (`$rows_grid`): the card's line is the grid's only frame; the grid takes the card's bottom corners when last. The first and last cells keep 1.25 rem, the card head's inset.
- The line under it (Rows shown / All rows, the pager) has its own padding and a line above it, in `.pg-round`.

## What are the "#" column and the totals lines?
- "#" (`.ws-wt-num`) is as wide as the handle and the number (width 1 %, start-aligned) and stays in view; no other column stays in view at any width.
- While the grid is scrolled sideways (`data-ws-wt-scrolled`, set by the screen's script on scroll) the first cell of every row, head and totals included, has a line and a 6 px soft shadow on its inner side (`ws_wtable_grid_style()`); none at rest. The totals word's ground stands over it. Before #16110 the passing cells ran into the numbers with no edge.
- The totals lines come from `ws_wtable_grid_totals_foot()` (`wtable_screen_grid.php`, pure; its caller for the page and a saved cell is `ws_wtable_grid_totals_html()`): the word ("Sum", "Average", "Smallest", "Largest") in the "#" cell, drawn out of it at the grid's left edge (`.ws-wt-total-name > span`, absolute, the cell's background) so it never widens "#"; the whole line in the meta text style. A line with no figure in any column is not drawn; none, no `tfoot`.
- Before, the words stood right-aligned in "#" and widened it, leaving an empty band before every row's number.

## What pins it?
- `tests/workspace_wtable_grid_test.php` (`test_ws_wtable_grid_totals_foot`), `tests/workspace_wtable_screen_bar_test.php` (the host's `pg-round`), `tests/workspace_wtable_list_test.php` (the body class).
- Why: plan `workspace-rounder-look` step RL9 (#13362), board L3 of `workspace-rounder-look-lists-drawing.md` (owner 2026-12-04).

Related: docs/memory/workspace/workflow-tables-screen-bar.md, docs/memory/workspace/workflow-tables-grid-drawer.md, docs/memory/ui/look-rounder-tokens.md, docs/memory/ui/phone-bars-one-row.md
