---
name: erp-api-stock-levels
description: GET /erp/stock/levels and POST /erp/stock/minimums: what low means (on sale, minimum set, count at or under it), the Recycle Bin left out, the one rule the Minimum stock screen shares (#14008)
---

## What does `low` mean on GET /erp/stock/levels?
- True for a product on sale (`enabled` 1) with its count at or under its own minimum, and for a part, on sale or not, at or under what the sets that hold it need (`minimum_for_bundles`); never for a set (`bundle` true). See `commerce/product-set-shown-whole.md`. It is what the Minimum stock screen's Low badge, its Low filter, the ERP dashboard and the low stock notice count (#5656).
- `?low=1` filters by the same rule. The field stays a boolean; the ERP API ships first in 2026.11.0, so no released client read the older meaning (count at or under the minimum, sale state ignored).
- Architect (2026-12-06): `low` follows the Minimum stock screen (#14008).

## Where is the rule written?
- Once, in `erp_stock_level_low($row)` (`includes/erp/stock_levels.php`), which asks the panel's `pg_product_stock_low()` without the shop's threshold (`commerce/low-stock-one-answer.md`): `erp_stock_minimum_cells()` and `erp_api_stock_level_present()` both call it, so the screen and the API cannot part again. A row without `enabled` counts as on sale.
- The SQL twin is `erp_stock_low_sql()`: the screen's Low filter, `erp_stock_low_products()`, `erp_stock_low_count()` and the API's `?low=1` read it. Change the two together; `tests/erp_stock_low_rule_test.php` holds them in step.

## Is a product off sale listed?
- Yes, with `enabled: false`, its count and its minimum, and `low: false` unless a set on sale needs more of it than is left.

## What about the catalogue's Recycle Bin?
- A binned product is not listed at all, with or without `low` (`pg_catalog_bin_live_sql('p')` in the list query), as on the screen.
- The counters leave it out the same way: `erp_stock_low_count()` (the Low tab's number, the ERP dashboard's Low stock card, the stock screen's heading, the API summary's `low_stock`), `erp_stock_low_products()` ("Most short") and the low stock bell notice (`erp_alert_low_stock()`). Before the ERP dashboard hunt they counted binned products, so the Low tab read a number its own list did not hold.
- POST /erp/stock/minimums answers a binned product as the screen's quick save does: as a missing product ("That product could not be found.", 422 on its `product_id` field), and the `levels` it returns are read with the same filter.
