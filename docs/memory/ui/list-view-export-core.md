---
name: list-view-export-core
description: Pure core of "Export this view to Excel" (list_view_export.php): the file's columns, cell text, typed export values, file name, the one-sheet write with a bold frozen heading
module: list_view_export
---

## What does the module hold?
- `includes/fn/list_view_export.php`, loaded by the export action, not by `functions.php`; no output. Only `pg_list_view_export_rows()` reads the database (the action's walk, `list-view-export-action.md`). Tests: `tests/list_view_export_test.php`.
- `pg_list_view_export_columns($columns, $asked)`: the asked keys the list has, in their order, once each; never kind `actions` or `image`; the first column put in front when not asked, unless it is itself an `image` or `actions` column (Contacts' Image, Duplicate Products' Image: before, the file always began with an Image column of empty cells). No usable key: the columns not `hidden`.
- `pg_list_view_export_text($html)`: scripts and styles dropped, an element the screen does not show dropped (`hidden` attribute or `d-none`: the gift card code's digits kept for the search came out twice, VX3), a `<br>` or a block tag read as a space, tags stripped, entities decoded, white space collapsed; with no text, the first `aria-label` or `title`.
- An element closed straight before the next one opens reads as a space, but for `<sup>`/`<sub>` (m²): badges side by side (variant set attributes, an offer's chips, WAF signs) came out as one word, "RedBlue".
- An icon font element (`material-icons`, `material-symbols`) reads as its `aria-label` or as nothing: its content is the icon's name (`task_alt`), not text.
- `pg_list_view_export_file_name($list, $time)`: `view_products` gives `products-2026-12-08.xlsx`; underscores become hyphens, `list` when no name is left.

## How does a row function give a cell a typed value?
- `pg_list_cell_export($cell, $type, $value)` in `includes/fn/list_paging.php`, beside `pg_list_cell()`. Types: `number`, `money` (integer minor units, rounded with `round()`), `date` (`Y-m-d` or a Unix time), `datetime` (`Y-m-d H:i[:s]` or a Unix time), `text`.
- A Unix time is read in the site's time zone (`date()`). `null` or `''` gives an empty cell. A value not of its type, or a date before 1900 (Excel has no number for it), leaves the cell untyped: it is written as its shown text.
- The value sits in the cell's `export` key; `pg_list_table_row_data()` sends only `html`, `class` and `attrs`, so it never reaches the browser (a test holds it).
- `pg_list_table_check_cell()` sets its own: "Yes" (`lang('Yes')`) or empty.

## How is a cell written?
- `pg_list_view_export_cell($cell, $column)`: money as a number of two decimals (125050 minor units is 1250.50) in format `#,##0.00`; a date through `pg_xlsx_date_cell()`; a date and time keeps its time format even at midnight.
- Everything else is the HTML's text through `pg_list_excel_text()`, an inline string: "00123" keeps its zero, "1.250,00" and "=1+1" stay text. No number or date is guessed from shown text.

## How is the file written?
- `pg_list_view_export_write($source, $columns, $rows_of, $path, $title)`: one sheet through `pg_xlsx_write_book()`, named by `$title` (the list's label). Returns the count of data rows written, or `false` with nothing left at `$path`.
- `$rows_of()` gives the rows once, as an array or a generator; a throw stops the write.
- `pg_xlsx_write_book()` takes a sheet option `heading`: the first row's text bold (style 5) and the row frozen. Cell key `f`: `money` (style 6) or `datetime`. Older callers write as before.

Related: docs/memory/ui/list-view-excel-export.md, docs/memory/ui/list-table-driver.md, docs/memory/platform/list-excel-export-limits.md
