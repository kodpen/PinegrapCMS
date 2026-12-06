---
name: bug-hunt-areas-import-products
description: Import Products bug hunt (2026-12-06, PR #14076): long rows, backslash cells, contact group access, spaced codes, rows without a code, .xlsx without cell references
module: ecommerce
---

## Which area was hunted?
- Import Products: `import_products.php`, `import_products_f.php` and the readers they call (upload, rows and columns, matching by product code, prices, stock, the result).

## What did the hunt fix?
- A cell over 100,000 bytes (a long full description of the CSV export) was cut and the rest of the line read as a new row. Rows are now read with no length limit: `pg_products_import_read_row()`.
- A spreadsheet cell ending in a backslash swallowed the next cell once converted (fputcsv), so the row's columns moved. Both converters write through `pg_products_import_write_row()`, which uses `pg_sheet_import_csv_line()`.
- A User-role user with the commerce right could file products under any contact group (`contact_group_id`), which Edit Product refuses. Such a row is left out and listed: `pg_products_import_contact_group_refused()`; an empty cell, 0 or the stored group pass.
- A code with spaces around it (" KALEM-01") matched no product and created a second one. The name cell is trimmed first: `pg_products_import_row_name()`; a code of `0` is now imported.
- A row with cells but no code was skipped without a word; it is now listed by number (`pg_products_import_row_has_text()`).
- A .xlsx written without cell references put every cell in column A and was refused; a cell without one is the column after the last. A column past `PG_SHEET_MAX_COLUMNS` refuses the file (a doctored `ZZZZZZ1` ran out of memory).

## What was read clean?
- Access by `validate_ecommerce_access()`, the token on the post, prices through `pg_products_import_price_read()` (`round()`, decimal comma, currency sign), the refusal lists, the update by id, the bin check, escaped names and headings in the result, the converted CSV removed after the run.

## What was not run?
- No database here: the import loop was not run. `tests/import_products_hunt_test.php` pins the helpers with temporary files and checks the loop's source.

Related: docs/memory/commerce/product-import-row-refusals.md, docs/memory/platform/product-import-sheets.md, docs/memory/workflow/bug-hunt.md
