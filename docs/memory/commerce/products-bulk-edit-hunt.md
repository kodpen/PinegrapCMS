---
name: products-bulk-edit-hunt
description: Bug hunt of the products list's Change Selected / Edit Selected (edit_products.php, 2026-12-12): bundles and refused location counts no longer reported as changed; what read clean, what was left
---

## What was the area?
- `edit_products.php` action `edit` (Change Selected / Edit Selected), with its helpers in `includes/explorer/handle_products_bulk.php` and `pg_bulk_price_change()`. Code only; no sandbox run (no screen drawn differently, only the notice text chosen).
- Left out: the Catalog Manager's own write paths (catalog-manager-hunt.md, PR #13647) and its bulk edit handler.

## What did it fix?
- A bundle's stock count was written, put back by `pg_bundle_refresh()`, and reported as "stock quantity changed" and counted as updated; with stock locations it was skipped but still counted and reported. Now skipped with its reason (products-bulk-change-stock-bin-price.md).
- A bundle priced as the sum of its products got the price change, which the refresh put back, while "price changed" was reported and a history entry queued. Now skipped with "A bundle priced as the sum of its products takes no price of its own.", as the quick edit and the API refuse it.
- A count refused at a stock location (past the top) counted the product as updated when it was the only change.
- Memory: api-webhook-stock-events.md still said the bulk edits only clear the out-of-stock mark (fixed by #4214).
- Tests: `tests/products_bulk_change_test.php`.

## What was left?
- Track Inventory on a bundle is written and put back by the refresh while the notice says "stock tracking on/off"; same class, left for a later hunt.
- The Catalog Manager bulk edit writes a bundle's count and summed price the same way (`handle_products_bulk.php` `pg_explorer_handle_products_bulk_edit()`); outside this hunt.
- Zone ids and the status value are taken from the post without a cast (the dialog posts clean values; the Catalog Manager casts zone ids).

## What read clean?
- Price: a value above zero, a decrease never at or below zero, an increase never lowers, past `PG_PRODUCT_PRICE_MAX` refused, minor units with `round()`; refused products not written when nothing else was asked; history only for moved prices.
- Stock: relative SQL inside the UPDATE, decrease stops at zero, out_of_stock by the shared rule or `pg_stock_refresh_out_of_stock()` after a relative write; binned products skipped before any write.
- Enable/disable: tag cloud, `seo_analysis_current = 0`, marketplace queue; zones, tax rate set/clear (NULL vs 0), HS code, country of origin, shelf.
- Site Log line and notice from one key; `inventory.changed` from the before/after rows; no `product.updated` (bulk edits are quiet, api-webhook-stock-events.md).
- Rights: `validate_ecommerce_access()` and the selection read with the list's own query and the user's rights (`pg_product_list_selected_ids()`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/products-bulk-change-stock-bin-price.md
