---
name: workflow-tables-export
description: A workflow table downloads as Excel or CSV, all rows or only what the filter shows, from the screen and GET /workspace/tables/{id}/export: who may, what each cell becomes, the shared xlsx writer
module: xlsx_write
---

## What does it do?
- Whoever may view the table (`ws_wtable_for()`, view) downloads it from "⋯", header "Download" (`ws_wtable_export_menu()`, TBM2): Excel and CSV; while the table view's filter or sort is on, also "Filtered Excel" and "Filtered CSV", which download only what the filter shows (short words: a two-line row overlapped the next in the head's menu). Before TBM2 it was one entry, Download as Excel (#8408).
- `workspace_wtables.php?id=<n>&download=xlsx|csv`, a GET, no token (it changes nothing); the filtered entries add the screen's query (`q`, `join`, `sort`, `dir`, `ws_wtable_query_params()`), read as the rows card reads it (`ws_wtable_query_from_screen()`). A query that does not fit downloads every row, as the screen then shows every row.
- The entries have no head key: in the document head's menu they read "Download: Excel" and so on, among the kind's own rows.
- `ws_wtable_export_write()` (wtable_screen.php) reads the rows, applies the query, fills lookups and writes the temporary file; the screen and the API both call it.
- Excel: one sheet named after the table (`pg_xlsx_sheet_title()`: no `[]*?/\:`, 31 letters), a bold frozen heading row, every row in the table's order (`ws_wtable_rows()`, the 5000-row limit). Before it a table left the Workspace only by copying cells.
- The file name is the table's name in ASCII (`ws_wtable_export_file_name($name, $id, $format)`, Turkish letters folded), `table-<id>.xlsx` / `.csv` when nothing is left.
- CSV (`ws_wtable_export_csv()`, pure): a UTF-8 byte order mark, the headings, every cell quoted by `pg_csv_export_line()` (the importers' reader); numbers with a dot, a date ISO, text cells and headings behind `pg_csv_formula_guard()`. The table import does not take the guard off yet: a text `=x` comes back as `'=x`.

## What does each cell become?
- `ws_wtable_export_cell()` beside `ws_wtable_screen_cell_text()` in `includes/workspace/wtable_screen.php`, pure, tested in `tests/workspace_wtable_export_test.php`.
- Number and formula: a number (text the store did not check stays text); a failed formula `#<CODE>` as the screen shows it.
- Money: its figure as a number (minor units over the column's decimals); the currency goes to the heading, `Price (EUR)` (`ws_wtable_export_sheet()`).
- Date: a real date cell (style 2, or 3 with a time), so it sorts; a value that is no date stays text.
- Person: the name; status: the label; checkbox: `lang('Yes')` / `lang('No')`; record link and text: what the screen shows.

## Where is the workbook written?
- `includes/fn/xlsx_write.php` (module `xlsx_write`, loaded by `functions.php`): `pg_xlsx_write_plain()`, `pg_xlsx_sheet_rows()`, `pg_xlsx_date_serial()`, `pg_xlsx_column_letter()`, `pg_xlsx_xml()`. Made from the ERP export's writer, which could not be shared as `includes/erp/export.php` stops without `PG_ERP_ENTRY`.
- `erp_export_write_plain_xlsx()`, `erp_export_sheet_rows()`, `erp_export_column_letter()` and `erp_export_xml()` stay as thin wrappers (the accountant pack calls them); the styles sheet gained the two date formats only.
- `pg_xlsx_write_book()` writes several sheets of the sheet reader's typed cells, one sheet at a time through a temporary file: the .xls copy as .xlsx (`platform/office-xls-preview.md`).
- A cell value `array('date' => 'Y-m-d' | 'Y-m-d H:i')` is a date; int/float a number; anything else inline text; '' and null leave the cell out.
- The download writes to a `tempnam()` file under `data/temp`, sends it and deletes it.

## Where is it in the API?
- `GET /workspace/tables/{id}/export` (`workspace.tables.export`, `workspace:read`, binary, no MCP tool): `format` xlsx (default) or csv, and the rows listing's `where`, `join`, `sort`, `dir` (`workflow-tables-query.md`); an unfit query 422 as the listing answers (`ws_api_wtable_query_refused()`).
