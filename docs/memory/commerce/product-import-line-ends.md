---
name: product-import-line-ends
description: An imported file whose line ends alone differ (CRLF, LF; #23236): Import Products and Key Codes keep the stored text and count the row unchanged; how the other imports compare
module: ecommerce
---

## When does Import Products count a product as updated?
- When the row's UPDATE changed a column (`mysqli_affected_rows()`), or its stock, shelves, market prices, form values or pictures changed. Only then is it stamped with the importer and the date.

## What of a file saved with other line ends? (#23236, PR #23241)
- A spreadsheet or an editor turns CRLF into LF, or back. A cell that differs from the stored text in line ends alone is replaced by the stored text before the write: `pg_import_line_ends_kept()` (`includes/fn/import_cell.php`), for a product's columns through `pg_products_import_line_ends_row()`, for the `sfc_`/`sfu_` form values in `pg_products_import_submit_form_write()`.
- So the product counts as "already held what the file says", and a product changed in one cell keeps the line ends of its other cells. The changed cell is written as the file has it.
- Before, every product with a text of several lines was counted as updated and stamped.

## Why did an apostrophe appear before a description?
- The export guards a text that begins with a line break: `'` and CRLF. Saved with LF, the guard was not known on the way back and `'` was stored. LF is a sign of the guard now (`core/csv-formula-guard.md`).
- An apostrophe stored that way before stays until the description is edited.

## How do the other imports compare?
- Import Key Codes: the note, with the same helper (`pg_key_code_import_changes()`); before, it had the same fault.
- Already without regard to line ends: campaign profiles, ERP accounts, corrections of submitted forms, translations.
- Import Contacts counts and stamps every contact it matched, changed or not, and says nothing of unchanged ones. So does a Data table's import with a key column: a matched row is written and counted updated even when nothing in it differs (`ws_wtable_row_update_store()`). Neither compares, so line ends play no part there. Import Users only adds.

## How was it tried?
- 96 products on a sandbox: the export as it is, LF, CRLF, as it is again, one cell changed (1 updated, 95 left), and an .xlsx saved again in LibreOffice; editor, date and texts of the untouched products stayed.

Tests: `tests/import_line_ends_test.php`.

Related: docs/memory/commerce/product-import-saved-numbers.md, docs/memory/platform/spreadsheet-round-trip.md, docs/memory/core/csv-formula-guard.md
