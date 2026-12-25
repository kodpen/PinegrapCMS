---
name: import-woocommerce-stock
description: WooCommerce import: a stock count with a part of a unit is rounded down and a negative one is 0, each named in the product's report line
module: importers
---

## What becomes of a stock count such as 2.5 or -3?
- `products.inventory_quantity` is whole units (`commerce/sale-by-weight-hunt.md`), so `2.5` and `2,5` are tracked as 2: rounded down, never up, as the part cannot be sold. `0.5` and a negative count, also written `'-3`, are 0.
- The product's line in the report says it once, so no product is closed without a word: the count and what it became, or how many of its variations were changed (`pg_import_woocommerce_stock_note()`). A variation that is left out is not counted.
- Symptom before: `2.5` came in as not tracked and could be sold without end; `-3` was set to 0 unsaid.

Tests: `tests/import_woocommerce_cells_test.php`.

Related: docs/memory/platform/import-woocommerce.md
