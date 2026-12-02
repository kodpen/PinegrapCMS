---
name: bug-hunt-areas-product-bundles
description: Second bug hunt of product bundles (2026-12-02): bundle card, stock from components, holds and pickup, checkout, Workspace and API writes; what was read and fixed
module: bundles
---

## What was the area, and what was read?
- Coordinator (2026-12-02): product bundles, after the first hunt (`bug-hunt-product-bundles.md`, #10680).
- Read: `includes/fn/bundles.php`, the Bundle card of `product_builder.php` and `assets/js/product_bundle.js`, the bundle parts of `stock_holds.php`, `stock_pickup.php`, `order_completion.php`, `workspace/changes.php`, the API `api_products_bundle_write()` and the bundle tests.
- Not touched, held by open PRs: `includes/fn/ecommerce.php`, `stock_sales.php`, `includes/api/outbound/orders.php` (cancel put-back, #12940), `product_builder.php` (#12924), `add_order.php` (#12930).

## What was fixed? (#12945)
- A bundle with Backorder off held none of its components that take back orders while the payment ran, though the cart check limits it by them: two checkouts could both take the last units. `pg_stock_hold_order_needs()` now holds them (`commerce/stock-holds.md`).
- The pickup filter did not count such components either, so a pickup location without them was offered (`commerce/stock-locations-pickup.md`).
- The Workspace's Stock change wrote a bundle's stock, which then stood until a component changed: refused in `ws_change_check()`.
- The API took a product in the Recycle Bin as a component: refused by `pg_bundle_component_problem()`, also shown on the Bundle card.
- A bundle sale's component stock moves carried the order id as `ref`, a plain line's the order number: now the number (`pg_bundle_sale_ref()`).
- A bundle switched off through the API kept the cached backorder as its setting: it takes `bundle_backorder` back, as the screen does.

## What was seen on the sandbox, and left?
- Product screen Bundle card, 1440 and 390 px, light and dark, three rows and a long name: no error, no sideways scroll. Left, `product_builder.php` held by #12924: at 390 px the fixed 8rem Quantity column squeezes the names to two or three words a line; at 1440 px "Discount on the Sum (%)" wraps and its field sits lower than Bundle Price's.

## What was read clean?
- Stock and price derivation, refresh and its guard, the cart allowance, the take and put-back, the API read and write checks, the MCP tool's schema (from the route's), the card's script (focus, keys, a product picked twice adds one).
