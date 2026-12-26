---
name: product-bundles
description: Product bundles (includes/fn/bundles.php): schema 11.0.54, contents, the cached stock and price and what refreshes them, the product screen card, the delete refusal
module: bundles
---

## What is stored? (11.0.54, PR #2646)
- `products.bundle`, `bundle_pricing` ('fixed'/'sum'), `bundle_discount_bp` (basis points). `product_bundle_items` (bundle_id, product_id, quantity, sort_order; UNIQUE (bundle_id, product_id)).
- `order_item_components`, `erp_invoice_item_components`: written by the sale and ERP steps.
- `erp_stock_moves`: `uniq_line_product (kind, line_id, product_id)` replaces `uniq_line` (added first).
- Before the step `pg_bundles_ready()` is false: all empty.

## How are stock and price derived?
- What is sold is `pg_bundle_stock_now()`: with stock locations the most ONE location can give ([[product-bundles-one-location]]). `pg_bundle_stock()`: least `floor(stock / quantity)` over tracked components, negative = none; no tracked component = untracked; no contents = tracked with 0 (cannot sell). Back order: [[product-bundles-backorder]].
- `pg_bundle_price()`: 'fixed' keeps `products.price`; 'sum' = `round(sum(price × qty) × (10000 − bp) / 10000)`.
- `pg_bundle_refresh($id)` writes what changed: stock through `pg_product_stock_changed(..., 'bundle')`, price with `pg_price_history_record()` and the marketplace queue.

## What refreshes a bundle, and which writers refuse it?
- [[product-bundles-refresh]].

## How is a bundle sold? (#2691)
- Counter sale and POST /orders: `pg_local_order_line_errors()` counts a bundle line by its tracked components' units with the other lines (a bundle without back orders limited by each); before #16203 a bundle and its component on two lines were each checked alone and sold the component past its stock.
- Counter sale (`pg_local_order_complete()`): a bundle line calls `pg_bundle_take_stock()`: one `order_item_components` row per component (`unit_cost` from `erp_product_costs.avg_cost`, `unit_price`: [[order-returns-set-parts]]), each tracked component goes down.
- Marketplace import (`mp_order_take_stock()`) the same, source `marketplace`; a cancel (`pg_order_stock_put_back()`) puts back what each took (`order-stock-taken.md`).
- Checkout (#2826): `pg_order_complete_line_stock()` sends a line passing `pg_bundle_sale_takes_components()` (pure) to `pg_bundle_take_stock(..., 'checkout')` before the plain take.
- `check_inventory()`: a bundle cart goes to `pg_bundle_check_inventory()`: every line against one pool at the order's location (`pg_bundle_cart_allowance()`, id order). A bundle with `backorder` 0: every tracked component limits it (#10680).

## Where else is a bundle handled?
- ERP: one invoice line, a stock move per component (`erp/erp-bundle-lines.md`). Storefront: [[product-bundles-storefront]]. Copy: [[product-duplicate]].

## What does the product screen do?
- Edit screen only: Bundle card (`pg_pb_render_bundle_card()`, `assets/js/product_bundle.js`), search via `add_order.php?request=search_products`, whose `component_refusal` (`pg_bundle_component_problem()`, translated) the card shows greyed beside a product it cannot add (#15079); hidden `bundle_card` marks its save.
- `pg_pb_validate_product_post()` refuses contents (`pg_bundle_items_refusal()`: not found, binned, bundle, donation, gift card, recurring, one that gives something when sold: [[product-bundle-parts-told]]) on an error page naming the product; a component cannot become one (`pg_bundle_switch_on_problem()`, #10680). While on, posted stock is ignored; off empties the contents. Empty notice and discount field: [[product-bundle-card-states]].

## Can a component be deleted?
- No: `pg_pb_delete_product()` returns false for a component and deletes a bundle's own contents rows; API `DELETE` 409 `product_in_bundle`. The Recycle Bin refuses a component (`pg_catalog_bin_product()` false; screen, list, API, Workspace say why).
