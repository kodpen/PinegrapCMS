---
name: workflow-tables-printed
description: A Data table on paper (Ctrl+P): every row and column of the grid, the heading on each sheet, "List every row", what the paper says while rows are missing
---

## What does a Data table print?
- Every row the page lists and every shown column, the heading row on each sheet, the totals once after the last row. The filter and the sorting stay: the paper shows the line that names them.
- `ws_wtable_grid_paper_style()` (`includes/workspace/wtable_screen_grid.php`), printed after `ws_wtable_grid_style()`: it opens the grid's own scroll box, which the panel's print block does not know, holds nothing at an edge, writes 11 px letters, lets a long text go on in the next line and leaves out the menus, handles, the pager and a writer's last two columns.
- Before #23318 the paper had only the rows and columns in view of the scroll box.

## How are all the rows of a long table printed?
- The grid lists 100 rows a page and Ctrl+P prints those. The first lines of the paper then say "This print holds 100 of 340 rows" (`ws_wtable_grid_paper_note()`).
- "List every row" under the grid (`rows=all`) puts every row the filter keeps on one page, "Show the rows in pages" goes back. The way of the Order Report: `ui/order-report-rows-in-parts.md`.
- That page is to read: no edit fields, row menus or handles for a writer either. A saved cell sends the ids of the shown rows, 100 at most (`ws_wtable_grid_shown_ids()`), and 5,000 rows of fields and menus make a heavy page.

## What does it cost?
- 5,000 rows (the limit of a table) with 11 columns: the server answers in 0.4 s with 6 MB, Chromium draws it in 12 s and makes the PDF in 20 to 30 s, 399 sheets upright, 264 across.

## How wide a table fits?
- 20 short columns fit an upright A4: Chromium makes the page smaller. A text column then breaks at each word; across is easier to read.
- Calendar and Gallery have no rules of their own here: their card moves to the second sheet and leaves the first with the title alone.

## What pins it?
- `tests/workspace_wtable_printed_test.php`. Related: `ui/panel-printed-pages.md`, `workspace/workflow-tables-totals.md`
