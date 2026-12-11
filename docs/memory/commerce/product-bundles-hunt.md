---
name: product-bundles-hunt
description: The product bundles bug hunt (2026-12-11, PR #15079): three faults fixed (API tracking flag, Workspace product change, the Bundle card's search), what read clean, what was left in issue #15086
module: bundles
---

## Which area did the hunt read?
- `includes/fn/bundles.php` whole, the Bundle card (`pg_pb_render_bundle_card()`, `assets/js/product_bundle.js`) on a sandbox at 1440 and 390 px, light and dark (contents with refused rows, the longest name, empty, search open, a refused save), and the writers of a bundle's cache.

## What did it fix?
- API product update: `inventory` sent to a bundle wrote its cached tracking; `false` sold it without limit until a component's next stock change. It now runs `pg_bundle_refresh()` before `pg_stock_tracking_sync()`.
- Workspace product change: `track_stock` on a bundle and `price` on a summed bundle are refused in `ws_change_check()`, as the quick cells and the API refuse them; `backorder` writes `bundle_backorder` and refreshes the bundle (`ws_change_write_product()`).
- The card's search offered gift cards, bundles, donations, recurring and private-access products; the save then ended on an error page. The search answer carries `component_refusal` and the card lists such a product greyed with the reason, not as a button.

## What read clean?
- `pg_bundle_stock()`, `pg_bundle_price()`, `pg_bundle_backorder()`, the discount input, `pg_bundle_cart_allowance()` (shared pool, minimum, no-backorder bundle), `pg_bundle_check_inventory()` with locations and holds.
- `pg_bundle_take_stock()` / `pg_bundle_return_stock()` and the counter, checkout and marketplace callers, stock holds and pickup needs, the catalog saving tokens, `edit_products.php` / `handle_products_bulk.php` refreshes, API bundle writes and price refusals, delete and bin refusals, copies.

## What was left?
- Issue #15086 (in `product_builder.php`, held by #15022 then): the card says nothing when a bundle has no contents (it cannot be sold), a refused save names no product and leaves the screen, and the discount field shows under a fixed price.
- A bundle in the Recycle Bin keeps its contents, so its components still cannot be deleted; the bundle can be restored, so that was not changed.
