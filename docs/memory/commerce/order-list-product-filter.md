---
name: order-list-product-filter
description: All Orders' exact product filter (product_id=) beside the Product Name search; what Edit Product's Performance card links open (#13145)
module: order_list
---

## Why product_id and not the Product Name filter?
- Product Name is a search: `LIKE '%text%'` on the SKU or name, so `GC10` also listed `GC100` and any name holding it, and it applies only with Advanced Filters on (#13145). `product_id` is exact: the orders holding an active (not saved-for-later) line of the product, the lines the card counts.
- All Orders: `pg_order_list_product_id()`, `pg_order_list_product_sql()` (an `orders.id IN (SELECT …)` subquery, so exports repeat no order), a line "Orders of the product …" with "Show every product" (`pg_order_list_product_note_html()`, `includes/fn/order_list.php`) under the quick filters. Applies with Advanced Filters closed; kept in the session like the other filters, cleared by `reset=true` or `product_id=` empty. Tests: `tests/order_list_product_test.php`.

## Where are the orders of a bundle that held the product?
- Out at first, as the card does not count them. When the product was ever sold in a bundle the line offers "Show the orders of its bundles too" (`product_bundles=1`, kept with the other filters, so exports and bulk choices read it) and then "Leave the bundles out". Read from `order_item_components`; an open cart's bundle has no such row yet. Tests: `tests/product_recall_test.php`.

Related: docs/memory/commerce/product-insights-card.md
