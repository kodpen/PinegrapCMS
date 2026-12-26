---
name: product-bundles-refresh
description: What refreshes a bundle's cached stock, tracking and price, and which stock, price and tracking writers refuse a bundle or put its cache back
module: bundles
---

## What refreshes a bundle?
- `pg_marketplace_product_changed()` calls `pg_bundle_refresh_for()` first: every stock and price writer ends there, `pg_product_stock_changed()` included; a static guard skips the bundle's own call. A transfer, a location turned on or off, closed or opened, another default and a shipping method's change: [[product-bundles-one-location]].
- Import Products ends with `pg_bundle_refresh_all()` (`pg_product_run_pay()`, also when an import cut off is given up), over a stock or price the file gave a bundle.
- A bundle's stock is never written directly: inventory API 409 `bundle` (bulk: status `bundle`); barcode screens, ERP stock count, Workspace Stock change refuse it; bulk edits (`edit_products.php`, `handle_products_bulk.php`) end with `pg_bundle_refresh()`, and Change Selected writes no count to a bundle at all (`pg_products_mass_bundle_skips()`); the quick stock cells (`pg_pb_quick_update()` code `bundle`, #2826; `handle_catalog_edit.php`) refuse it.
- A sum-priced bundle takes no typed price: API bulk prices, Products list, Change Selected (skipped, not counted), Catalog Manager quick price and a Workspace product change refuse it (code `bundle`) (`pg_bundle_price_is_summed()`). `pg_bundle_refresh_for()` skips the bundle itself. When the refresh moves the price, `pg_bundle_refresh()` writes the audit trail's line for the bundle (#18640); a stock change alone writes none.
- Its tracking flag is a cache too: a Workspace product change refuses `track_stock` on a bundle; an API product update that sends `inventory` refreshes the bundle before the locations follow (#15079; before, `inventory: false` sold the bundle without limit until a component's next change).
- A cancel or restore never writes a bundle's stock: a line sold while the product was still plain gives nothing back to it (`pg_stock_row_moves_stock()`, `pg_stock_put_back_units()`, #16203); before, it raised the cache past what the components allow and sent that to the marketplaces.

Related: [[product-bundles]], [[product-bundles-backorder]].
