---
name: products-quick-edit-hunt
description: Bug hunt of the Products list quick edit (2026-12-18): the stale stock overwrite and the wrapped price fixed, what read clean, what was left
module: product_list
---

## What was looked at?
- `product_builder.php` from `pg_pb_quick_edit_columns()` to the end: the More fields (`pg_pb_quick_edit_more_fields()`, `pg_pb_quick_more_change()`), the choices and zones, the Dim cell, `pg_pb_list_cells()`, `pg_pb_stock_cell_tone()`, `pg_pb_quick_update()`; its endpoint in `view_products.php`; the row in `includes/fn/product_list.php`; `pg_list_edit_request()` / `pg_list_edit_parse()`; the driver's `writeAll()` and undo in `assets/js/pg_list_table_edit.js`.

## What was fixed?
- The Inventory Quantity cell wrote its number blindly: stock 10 on screen, a checkout took 3, typing 12 stored 12 and put the 3 sold units back on the shelf (and announced 7→12). `pg_pb_quick_update()` now takes the cell's `was` (`view_products.php` hands `$edit['was']` on), decides with Edit Product's `pg_pb_stock_save_action()` and writes only over the stored count (`pg_pb_update_row()`'s new `$guard`).
- A count that moved answers `changed`: "The stock of this product changed after the list was drawn: it is now N. The count you typed was not saved." Apply to selected rows and undo send each cell's own `was`, so they are guarded too.
- The Price cell checked the column top after the integer cast: a figure above PHP's integer range wrapped, so `184467440737095516,16` was saved as a price of 0 and a figure near 2^63 as a negative price. `pg_pb_quick_price_cents()` (pure) checks `pg_pb_price_above_column_top()` first, as the product screen does.
- Tests: `tests/product_quick_edit_hunt_test.php`.

## What read clean?
- CSRF (`hash_equals()` on the session token), the role gate (manager or above, or the e-commerce right; a role-3 user's contact groups are their own).
- Recycle Bin rows refused, untracked stock and stock per location refused, bundle stock and summed bundle price refused, compare-at price bounds, extra shipping bound.
- Weight and Dim converted from the site's units to pounds and inches, default quantity inside min/max, product code uniqueness, e-mail BCC checks, choices and zones checked against the user's own choices, cell escaping (`h()`, `prepare_amount()`), every message through `lang()`.
- Price history, marketplace queue, `product.updated`, tag cloud and SEO stale mark on the columns that need them; the stock tone of `pg_pb_stock_cell_tone()` (`product-list-stock-views.md`).

## What was left, and why?
- A bundle's stock cell and a summed bundle's price cell still open as fields and are refused on save with a clear message: the list's read (`pg_product_list_select()`) carries no bundle columns, and drawing them as text is a screen change of its own.
- A compare-at price below the price is saved, as on the product screen; no screen holds the two against each other.
- Selection type Donation or Recurring Payment can be set on a bundle's component, as on the product screen; `pg_bundle_component_problem()` is read only when a bundle's contents are saved.

Related: docs/memory/commerce/product-stock-edit-was.md, docs/memory/ui/list-table-quick-edit-values.md, docs/memory/commerce/catalog-edit-hunt.md
