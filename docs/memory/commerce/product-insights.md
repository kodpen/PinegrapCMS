---
name: product-insights
description: Edit Product's Performance card, start file: the owner's ask, what each figure counts (units sold, revenue, views, conversion, returns, margin, left carts), what was left out
module: product_insights
---

## What is it and why?
- Owner (2026-11-22): Edit Product shows the product's figures, units sold and the times it was left in a cart his two examples; the drawing was accepted with "onay" (`workflow/decisions-made-panel-15.md`).
- Built in #11094 (readers, `product-insights-module.md`) and #11138 (head and card, `product-insights-card.md`). Drawing: `commerce-screens-drawing/product.html` (removed once built; in git at `592ad1f18a`).
- Edit Product (`edit_product.php`, drawn by `product_builder.php`) is a kept screen: only the head and the card were let into its file (`ui/look-kept-screens.md`).

## What is on the screen?
- A head under the breadcrumb: cover, title, status and stock pills, SKU with copy, price, first group, last change; Duplicate, Product Form, View on site.
- "Performance": the first section and rail entry, on Edit Product only. Period 30 days, 12 months or All; eight figures, a bar chart of units sold, "Carts and interest", the foot "Orders of this product".
- Read only, no part of Save; it loads after the page has opened.

## Which sales count?
- Lines of the product (`order_items.product_id`) on orders `pg_customer_value_order_counts()` counts (complete or exported, no `cancelled_at`, not refunded in full; `pg_product_insights_counted_sql()`), by order date in the period. Cancelled and fully refunded orders are out (#11815); a partly refunded one counts in full. A product sold inside a bundle counts by its own line only.
- Units sold: sum of quantity. Orders: different orders. Revenue: price times quantity in base units, an order charged in another currency at its rate (`pg_product_insights_revenue_sql()`). Last sale: the newest order date, whatever the period.
- The change line compares with the period of the same length right before; All has none, nor a figure whose earlier value is zero.

## What are Views, Conversion, Returns and Margin?
- Views: the product's rows of `visitor_content_hourly` (`visitors/visitors-content.md`). With visitor statistics off, or before the rollup's first day, Views and Conversion are left out.
- Conversion: orders placed on the site (no marketplace or till sale) divided by views, one decimal, from 20 views, at most 100%.
- Returns: units on returns that hold goods (`pg_return_holds_goods()`: open, refunded, or closed after something was sent, received or paid back), with their share of units sold. A request withdrawn before that, or rejected, is no return (#11815).
- Margin: profit's share of revenue, the cost taken as the order's Profit card takes it; left out with no cost known. Shown only where the Profit card would show (`erp/erp-order-profit-screens.md`).

## What counts under "Carts and interest"?
- Left in carts: incomplete orders (not the till's) with an active line of the product, last changed in the period and at least 6 hours ago (`pg_cart_recovery_is_left()`); carts and units. View carts opens All Orders on incomplete orders with the Product Name filter.
- In open carts: the same, changed under 6 hours ago. Saved for later, Favourites (different owners in `wishlist_items`), Waiting for stock (unsent `stock_notify` rows), Rating: today's state; each line only when its feature is on.

## How long is a read kept, and what is never shown?
- Ten minutes per product and period in the session, no table; saving the product does not empty it (`product-insights-module.md`).
- No customer name or address: counts only. Its links lead to lists with their own access rules.

## What was left out?
- A variant set's total, a comparison of products, "bought together", an export of the figures, the same card on a product group. Each would be a new plan.

Related: docs/memory/commerce/product-insights-module.md, docs/memory/commerce/product-insights-card.md, docs/memory/commerce/customer-rhythm.md, docs/memory/ui/look-kept-screens.md
