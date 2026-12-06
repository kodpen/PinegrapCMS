---
name: bug-hunt-areas-product-export
description: Bug hunt of the product export (export_products_f.php, 2026-12-06): three faults fixed in the workbook and the submit form columns, two bug issues, what read clean
---

## Which area was hunted?
- `pinegrap/export_products_f.php`: the products CSV (Products › Export Products, Catalog Manager export) and the Catalog Manager's `.xlsx`: columns, order, money in minor units, submit form, stock and market columns, the filters and sort carried from the Products list, file names.
- Earlier hunts there, not repeated: the CSV formula guard (`bug-hunt-areas-csv-import-export.md`), the Recycle Bin left out (`commerce/product-price-bound-and-export.md`).

## What did the hunt's PR fix?
- The workbook broke on a text holding a byte that is no UTF-8 or U+FFFE/U+FFFF: XML refuses them. `pg_products_export_xml()` replaces the first (`mb_scrub()`) and drops the others, after the control characters it already dropped.
- A submit form value whose form field was deleted (LEFT JOIN, no name) made a nameless `sfc_` or `sfu_` column in every export. `pg_products_export_submit_form_fields()` (pure) leaves those out and compares names as strings, so `1` and `01` stay two columns.
- The workbook download's failures said "The file could not be read." (an import message). No zip extension now says so; a temp file, sheet or zip failure says "The export file could not be created. Please try again.", removes the temp files made so far, and a failed `ZipArchive::close()` no longer sends a broken file (`pg_products_export_xlsx_fail()`).

## What was left as a bug issue?
- #13964: a custom product field labelled like a fixed heading (`Brand`, `Notes`, …): the import maps both headings to the custom field. Needs a decision on which wins.
- #13965: a cell over 32,767 characters makes Excel repair the workbook; cutting it would shorten the text on the next import. Needs a decision.

## What was read clean?
- Money: `%01.2lf` of minor units / 100 matches integer formatting for every value 0 to 3,000,000 and at 2^52; `compare_at_price` empty for none; `tax_rate` NULL as an empty cell, read back as NULL.
- Every importer heading is written (`tests/export_import_columns_test.php`); stock and market columns keep the headings' order; the Products list's view WHERE (Recycle Bin included) and its sort (impact as last change) reach the CSV.
- File name: the plain and the UTF-8 forms, a group name's control characters stripped by `export_products.php`.

## What was left alone and why?
- No shelf column: "No export column yet" in `commerce/pick-pack-shelf-address.md`, a feature not a fault.
- `submit_form_update_where_value` is written without the formula guard: typed by a panel user only, and the import unguards every cell; noted, not changed.
- The table is built whole in memory before the writers run; no catalog was measured, so nothing was changed.

## What was not run?
- No database or Excel here: `tests/product_export_hunt_test.php` covers the XML text, a sheet parsed by SimpleXML, the submit form reading, and source checks of the workbook failures.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-csv-import-export.md, docs/memory/platform/list-excel-export-limits.md
