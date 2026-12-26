---
name: erp-stock-minimums-hunt
description: Bug hunt of ERP Minimum stock (erp_stock_minimums.php, 2026-12-06, PR #14000): the two faults fixed (Recycle Bin, Low badge off sale), the API issue opened, what read clean
---

## What was read?
- `erp_stock_minimums.php`, `includes/erp/stock_levels.php` (rows, save, quick save, cells, low count), the quick edit gate `pg_list_edit_request()` and its integer parse, `validate_erp_access()`.

## What was fixed?
- Products in the catalogue's Recycle Bin were listed on Minimum stock and their minimum could be changed in place. `erp_stock_minimum_rows()` and `erp_stock_minimum_quick_save()` now add `pg_catalog_bin_live_sql('p')`; a quick edit naming a binned product answers "Product not found.".
- The stock cell drew the red Low badge on a product off sale, while the Low filter and its counter leave it out (#5656). `erp_stock_minimum_cells()` marks a product off sale Low only when a set on sale still needs it (`commerce/product-set-shown-whole.md`; a row without the key counts as on sale); the quick save reads `p.enabled` for the redrawn cell.

## What was left as an issue?
- `GET /erp/stock-levels`: `low=1` and the `low` flag ignore `enabled` and list binned products (#14008). The flag is API contract, so its meaning waits for the architect.

## What read clean?
- Access: the quick edit's own gate matches `validate_erp_access()`, the accountant's read-only right included; the page draws no edit input for it. CSRF: the session token is checked with `hash_equals()`.
- Values: the integer column refuses decimals, a comma, negatives and anything over 1,000,000; empty or 0 clears the minimum. The product id must be a positive number.
- Untracked products are neither listed nor counted; a quick edit on one says to turn tracking on. Names and codes are escaped with `h()`.
