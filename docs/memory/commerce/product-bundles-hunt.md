---
name: product-bundles-hunt
description: The product bundles bug hunts (2026-12-11 PR #15079, 2026-12-18 PR #16203): faults fixed, what read clean, what was left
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
- Issue #15086 (in `product_builder.php`, held by #15022 then): the empty bundle, the refused save and the discount field; fixed as [[product-bundle-card-states]].
- A bundle in the Recycle Bin keeps its contents, so its components still cannot be deleted; the bundle can be restored, so that was not changed.

## What did the second hunt (2026-12-18, #16203) fix?
- Counter sale and POST /orders: a bundle and its component on two lines passed the stock check alone each; the line check now counts components (see [[product-bundles]]).
- Cancel and restore of a line sold before its product became a bundle wrote the bundle's cached stock (see [[product-bundles-refresh]]).

## What did it read clean?
- The checkout and marketplace takes, partial marketplace line drops, the ERP invoice component moves and order profit, the supplier feed, bulk and Workspace writers, contents rules. Returns move no stock.
