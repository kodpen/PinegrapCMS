---
name: spreadsheet-round-trip
description: Lists with an export and an import taken through a spreadsheet and back (2026-12-22, #17991): what a spreadsheet does to a file, the shared helpers, what was fixed, clean and left
module: sheet_import
---

## What does a spreadsheet do to an exported CSV file?
- Turkish Excel: semicolons, Windows-1254, 06100 becomes 6100, +905… loses its plus, twelve digits or more become 1,23457E+15, dates become 31.12.2026, TRUE becomes DOĞRU, an emptied row becomes `;;;;`. The guard apostrophe before = + - @ stays in the cell.
- That is a file split into columns. A comma export opened by double click there stands in one cell a row: [[csv-rows-in-one-cell]].
- LibreOffice also turns a code like 1E5 into 100000.
- Line ends inside a cell change (CRLF to LF): `commerce/product-import-line-ends.md`.

## Which helpers tell the damage?
- `pg_sheet_shortened_number($cell)`: a number written as 1,23457E+15.
- `pg_sheet_damaged_number($cell, $stored)`: the cell is only what is left of the stored number; an importer that finds its record keeps the stored value then.
- `pg_key_code_import_damaged($code, $zero_codes)`: the reason a key code not on file is refused. All three in `includes/fn/sheet_import.php`, tested in `tests/sheet_saved_numbers_test.php` and `tests/key_code_import_test.php`.

## What was fixed?
- Key codes: 00123 saved as 123, and a long code saved as 1,23457E+15, were added as new working codes beside the original. They are listed as "Line n: …" now.
- ERP accounts: `erp-account-csv-reimport.md`.
- Campaign profiles: a row that changes nothing was written, stamped and counted as updated (`pg_email_campaign_profile_import_unchanged()`).
- Products: `commerce/product-import-saved-numbers.md`.
- Short links: an emptied row was reported as "Name is required".

## Which pairs read clean?
- Translations (rows matched by hash, unchanged rows counted), shipments, and the "Export to Excel" workbooks of key codes, campaign profiles and short links.

## Which lists have only one side?
- Export only: gift cards, orders, users' lists and the reports. Import only: Import Users, bank statements, supplier feeds. The import of a system theme's CSV file cannot be reached: Create Theme refuses the System type.

## What was left?
- Open issues: a data table's ticks from a German, Spanish or French panel (#17997) and the incomplete status in another panel language (#17999).
- A key code that is the word TRUE comes back as DOĞRU and is added as a new code.

Related: docs/memory/platform/panel-files-round-trip-hunt.md, docs/memory/erp/erp-account-csv-reimport.md, docs/memory/platform/sheet-reader-leading-zeros.md
