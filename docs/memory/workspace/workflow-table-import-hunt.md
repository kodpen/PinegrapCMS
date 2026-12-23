---
name: workflow-table-import-hunt
description: Bug hunt of the workflow table file import (2026-12-17): files read, the four faults fixed (UTF-16 CSV, 16-digit figures, DOĞRU/YANLIŞ, money overflow), what read clean, what was left
---

## What was read?
- `includes/workspace/wtable_import.php` whole; `workspace_wtables.php` `import_read`, `import_note`, `import_write`, `import_cancel`; `api_wtables.php` `ws_api_wtables_import()` and `ws_api_wtable_import_file()`; `import_products_f.php` `pg_products_import_to_csv()` and `pg_sheet_cell_text()` where the import uses them; the store's cell checks in `wtables.php`.

## Which faults were fixed?
- A UTF-16 CSV was read as Windows-1254 bytes, every value full of NULs; now read from a UTF-8 copy (`workflow-table-import-values.md`).
- A column of 16-digit figures was guessed Number and every row refused `out_of_range`; it stays text now.
- DOĞRU/YANLIŞ (Turkish Excel's TRUE/FALSE) was guessed Status and refused by a checkbox column; read as ticks now.
- An amount past 10^15 minor units wrapped to a garbage integer; the store now refuses it `out_of_range`.
- Tests: `tests/workspace_wtable_import_values_test.php`.

## What read clean?
- Header names: empty, repeated (case and Turkish I aside), cut under the name length; a renamed duplicate stays unique.
- Separators (`;` `,` tab outside quotes), BOM, blank lines above the header, quoted fields with line breaks, Windows-1254.
- Numbers with both marks, repeated thousands marks, site-dependent lone marks; phone numbers, postal codes, `+` codes stay text; percentages (`%18`) stay text.
- Rights: the panel and the API check write access before reading and again in `ws_wtable_import_check()`; every row goes through `ws_wtable_row_create()` / `_update()`.
- A refused cell skips only its row with line and column codes; any other refusal stops and counts the rest. The dry run and the write agree on keys, `key_empty`, room.
- Limits: upload size before reading, 5,001 lines read, 50 header columns refused before the confirmation.
- The kept temp file: path checked in the temp folder by name before reading or deleting.

## What was left, and why?
- Slash dates are read in the site's date order (`core/import-cell-reader.md`); a file written in the other order whose days are all 12 or less is read with day and month swapped. The order is not guessed from the column.
- `fgetcsv()` keeps `\` as its escape character (PHP 7.1 has no empty escape): a quoted value ending in a backslash swallows the next field. Rare in real files.
- Line numbers in the report count the lines read, blank lines dropped, so a file with blank lines between rows names a later row by a smaller number.
- A status column chosen for a column of more than 50 labels is refused with the column's name before anything is written; clear, so left.
