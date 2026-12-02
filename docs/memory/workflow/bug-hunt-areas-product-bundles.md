---
name: bug-hunt-areas-product-bundles
description: Second bug hunt of product bundles (2026-12-02): bundle card, stock from components, holds and pickup, checkout, Workspace and API writes; what was read and fixed
module: bundles
---

## What was the area, and what was read?
- Coordinator (2026-12-02): product bundles, after the first hunt (`bug-hunt-product-bundles.md`, #10680).
- Read: `includes/fn/bundles.php`, the Bundle card of `product_builder.php` and `assets/js/product_bundle.js`, the bundle parts of `stock_holds.php`, `stock_pickup.php`, `order_completion.php`, `workspace/changes.php`, the API `api_products_bundle_write()` and the bundle tests.
- Not touched, held by open PRs: `includes/fn/ecommerce.php`, `stock_sales.php`, `includes/api/outbound/orders.php` (cancel put-back, #12940), `product_builder.php` (#12924), `add_order.php` (#12930).

## What was fixed?
- (Filled in when the PR is ready.)
