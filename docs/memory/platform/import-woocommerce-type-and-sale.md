---
name: import-woocommerce-type-and-sale
description: WooCommerce import: the Type cell's virtual and downloadable flags, and a sale price counted only on its Date sale price starts/ends days (#13340)
module: importers
---

## How is the Type cell read?
- WooCommerce adds the product's flags to it: `simple, virtual`, `variable, downloadable`, `variation, downloadable, virtual`. `pg_import_woocommerce_type()` (`includes/import/woocommerce.php`) reads variable, variation or simple among its parts; any other cell is kept as written in lower case. The first pass, `_next()` and the item all use it.
- Why: before #13340 the first pass and `_next()` compared the whole cell, so a virtual or downloadable variation was not gathered under its parent. It failed as an orphan ("Its parent product … is not in the file") and its parent was refused with no variation.

## When is the sale price the price?
- `pg_import_woocommerce_money($row, $today)`: only when today (server date, Y-m-d) is not before `Date sale price starts` and not after `Date sale price ends`; both days count, an empty, zero (0000-00-00) or unreadable day sets no limit. Outside them the regular price is the price and there is no compare-at price.
- A product has no sale days here, so the report says it (`pg_import_woocommerce_sale_note()`): the day the old shop ends a running sale, as the price stays until somebody changes it, and a sale planned for later that was not taken.
- Why: the export keeps a sale planned for later in Sale price with its days; before #13340 the product sold at the sale price from the import on.

Tests: `test_import_woocommerce_virtual_variations`, `test_import_woocommerce_sale_window` in `tests/import_woocommerce_test.php`.
