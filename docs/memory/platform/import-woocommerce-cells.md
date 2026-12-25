---
name: import-woocommerce-cells
description: WooCommerce import: a backslash in a cell means nothing (escape "\0", one reader for every pass), a stock count with a part of a unit is rounded down with a note
module: importers
---

## How is a row split into cells?
- `pg_import_woocommerce_cells()` (`includes/import/woocommerce.php`) is the only `fgetcsv()` of the file: headings, the look at the first rows, the check of a file in another language, the first pass, the items and the variation rows. The variation rows are found by byte offset, so a pass that read otherwise would land inside a row.
- The escape character is the NUL byte `"\0"`, as in WooCommerce's own exporter (`abstract-wc-csv-exporter.php`) and importer (`class-wc-product-csv-importer.php`): plain CSV, a quote is doubled, a backslash means nothing.
- Not `pg_csv_escape_char()`: before PHP 7.4 it is a backslash, as `''` is not taken there. `"\0"` is one character, so 7.1 takes it, and passing it is not deprecated on 8.4 and later.
- Symptom before: a cell with a backslash before a quote (`3\"`) or at its end (`C:\`) ran into the next cells. The name held the description, price and stock were lost, and a variation was not found under its parent.

## What becomes of a stock count such as 2.5?
- `products.inventory_quantity` is whole units (`commerce/sale-by-weight-hunt.md`), so `2.5` and `2,5` are tracked as 2: rounded down, never up, as the part cannot be sold. A negative count is 0, also written `'-3`.
- The product's line in the report says it once: the count, or how many of its variations were rounded down (`pg_import_woocommerce_stock_note()`). A variation that is left out is not counted.
- Symptom before: the product came in as not tracked and could be sold without end.

Tests: `tests/import_woocommerce_cells_test.php`.

Related: docs/memory/platform/import-woocommerce.md, docs/memory/core/csv-escape-argument.md
