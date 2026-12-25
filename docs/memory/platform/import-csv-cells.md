---
name: import-csv-cells
description: Content import: a backslash in a CSV cell means nothing; WooCommerce, Shopify, Wix, Squarespace, Webflow and collections read rows with pg_import_csv_cells() (escape "\0"), and why not '' or '\\'
module: importers
---

## How is a row split into cells?
- `pg_import_csv_cells($handle, $separator)` (`includes/fn/importers.php`) is the `fgetcsv()` of every CSV reader in `includes/import/`: a new reader or pass uses it. Variation rows are found by byte offset, so a pass that read otherwise would land inside a row.
- The escape character is the NUL byte `"\0"`: plain CSV, a quote is doubled, a backslash means nothing. WooCommerce's exporter and importer pass the same (`abstract-wc-csv-exporter.php`, `class-wc-product-csv-importer.php`, read 2026-12-25).
- Not `pg_csv_escape_char()`: before PHP 7.4 it is a backslash, as `''` is not taken there. `"\0"` is one character, so 7.1 takes it, and passing it is not deprecated on 8.4 and later.
- Symptom before: a cell with a backslash before a quote (`3\"`) or at its end (`C:\`) ran into the next cells. The name held the description, price and stock were lost, and a variation was not found under its parent.

## Do the other platforms write plain CSV too?
- Shopify, Wix, Squarespace and Webflow do not document how they write a quote (help pages searched 2026-12-25). Nothing found shows a backslash used as an escape, and HTML descriptions with doubled quotes were read all along, so they are taken as plain CSV.
- Shopify's heading line still passes `'\\'`: its headings are fixed names without a backslash, and it ends before the first row.

Tests: `tests/import_csv_cells_test.php`, `tests/import_woocommerce_cells_test.php`.

Related: docs/memory/core/csv-escape-argument.md, docs/memory/platform/import-framework.md
