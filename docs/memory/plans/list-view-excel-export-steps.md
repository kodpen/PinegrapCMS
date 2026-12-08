---
name: list-view-excel-export-steps
description: Plan list-view-excel-export, steps VX1 and VX2: the pure core and the export of server lists; files, functions, tests and the lists to try
priority: 6
---

## VX1: what does the pure core do?
- New module `includes/fn/list_view_export.php` (named in its memory file's `module:`), no screen, no query. Every rule of `list-view-excel-export-file.md` is one pure function with a test, red first: `tests/list_view_export_test.php`.
- `pg_list_view_export_columns($columns, $asked)`: the columns of the file. `pg_list_view_export_text($html)`: a cell's text. `pg_list_view_export_cell($cell, $column)`: the writer's cell. `pg_list_view_export_file_name($list, $time)`.
- `pg_list_cell_export(array $cell, $type, $value)` beside `pg_list_cell()` (`includes/fn/list_paging.php`): sets the cell's export value. `pg_list_table_row_data()` must not send it to the browser: a test holds that. `pg_list_table_check_cell()` sets its own.
- `pg_list_view_export_write($source, $columns, $rows_of, $path)`: one sheet through `pg_xlsx_write_book()`. The bold frozen heading row is `pg_xlsx_write_plain()`'s today: give `pg_xlsx_write_book()` a sheet option for it, never a second writer.
- Tests name: an unknown key, `actions` and `image` dropped, the first column kept; text from nested tags, entities, an icon with `aria-label`; "00123" and "=1+1" stay text; a money value of 125050 minor units is 1250.50; a written file read back with the sheet reader holds the same cells.

## VX2: what does the export of a server list do?
- Action `list_table_export` in `includes/panel/lists.php`, built like `pg_panel_list_table_rows()`: `validate_user()`, `validate_token()`, the list's definition, its source function as the gate (403 on null), sort, search, selection.
- It walks the keyset batches until `next` is null. `pg_list_table_page()` reads `pg_list_table_batch()` (100) rows: give the walk a batch of 1,000 by an argument, the rows action unchanged. The first batch's `total` decides the row limit before anything is written.
- Posted by a hidden form, so the browser downloads: `list`, `params`, `sort`, `search`, `columns`, `selection`. The answer is the file, or the list's screen with the refusal.
- `pg_list_table_html()` prints the button; `assets/js/pg_list_table.js` (a bundle: the source is edited, `pg_list_table.min.js` never committed) fills the form and changes the title with the selection. New texts through `lang()` and `tools/tr_add.php`.
- Test: `tests/list_view_export_action_test.php` for the pure parts of the request (columns, selection, limit); the walk on a sandbox.
- Sandbox, 1,440 and 390 px, light and dark: All Pages, All Users, All Contacts, All Products, Submitted Forms, Site Log. On each: a column hidden and two columns swapped, a filter, a search, a two-level sort; three rows selected; "All N rows selected". Open every file and compare its rows and their order with the screen. Products with more than 1,000 rows: the file's row count equals the list's count.

Related: docs/memory/plans/list-view-excel-export.md, docs/memory/plans/list-view-excel-export-printed.md, docs/memory/plans/list-view-excel-export-file.md, docs/memory/ui/list-table-driver.md
