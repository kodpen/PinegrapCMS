---
name: list-view-excel-export
description: "Export this view to Excel" on every panel list as a whole: what the file holds, limits and refusals, typed cells, what checks a new list, where each part is written up
module: list_view_export
---

## What is it, and why?
- Every list the driver draws (`includes/fn/list_table.php`, both modes) has one icon button in its bar, "Export this view to Excel" ("Export the selected rows to Excel" with rows selected). Driver code: no screen has export code of its own.
- Owner (2026-12-08, `workflow/decisions-made-product-186.md`): a customer gets a list as an Excel table that holds what the screen shows; a hidden column is not in the file, the filter and the sort are followed.
- Today's "Export to Excel" of a screen's own menu (`platform/list-excel-export.md`), the CSV exports and the Products workbook stay as they are.

## What does the file hold?
- The shown columns in their shown order, never kind `actions` or `image`; the first column always. The heading row bold and frozen. No record id, no hidden column, no marker of its list.
- The selected rows, or every row of the view (not only the loaded batches). The server reads the rows again with the user's rights; it never writes cell text the browser posted.
- Server lists: `list-view-export-action.md`. Lists printed whole (a session ticket, a second GET): `list-view-export-printed.md`. The pure core and how a cell is written: `list-view-export-core.md`.

## How does a cell get a number, an amount or a date?
- A row function gives the value from its record with `pg_list_cell_export()` (one cell) or `pg_list_cells_export()` (several, from a pure figures function); never parsed back from the shown text. Without one the cell is its text, so "00123" keeps its zero.
- A moment is the record's own in the site's time zone; a day without a time is a date, not midnight. An unknown moment (0, NULL) is an empty cell, never 1970.
- Money is typed only where every row is in the site's currency; a column of mixed currencies stays text.
- A cell whose word or dash has no figure behind it keeps its text. A "by <user>", a state pill or a "3 days ago" line beside a moment is not in the file: the cell is the moment.
- Which columns of which lists: commerce `list-view-export-values-commerce.md`, ERP `list-view-export-erp-values.md`, the rest `list-view-export-values-rest.md`.

## What are the limits?
- At most 100,000 rows from a server list, 20,000 ids from a list printed whole; above it no file, the refusal names the count and the limit. A failed query or write, or rows written not equal to rows read: no file. Never a short file without a word.
- Not printed when PHP has no `ZipArchive`. File name `<list>-<YYYY-MM-DD>.xlsx`, one Site Log line.

## What checks a new list?
- `tests/list_view_export_values_all_test.php` walks `pg_list_table_definitions()`: every `number`, `money` or `date` column gets a typed value from the list's row builder in `tests/helpers/list_view_export_rows.php`, or stands in the test's own list of columns that stay text, with its reason. A new server list adds its builder.
- `tests/list_view_export_screens_test.php`: no output before `pg_list_table_printed()` on any screen.
- A list printed whole has no table to walk: its row function types its cells, and a `pg_list_table_when_cell()` moment is typed by the helper itself.

## What is left for later?
- The import of a view file is its own plan (`workflow/decisions-made-product-186.md` holds the rules proposed for it). A file made by this export carries nothing an import could find a row by.

Related: docs/memory/ui/list-view-export-core.md, docs/memory/ui/list-view-export-action.md, docs/memory/ui/list-view-export-printed.md, docs/memory/ui/list-table-overview.md, docs/memory/workflow/decisions-made-product-186.md
