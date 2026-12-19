---
name: dashboard-operations-desk-hunt
description: Operations Desk bug hunt (widget 9, ops card, 2026-12-19): refund wait from the cancellation, the parcels lane's "All Orders" link, what read clean, what was left
---

## Which area was it?
- `includes/dashboard/widgets/widget_9.php` (the old dashboard's Operations Desk) and `includes/dashboard/v2/cards/ops.php` (the new dashboard's card), with the Next up card's use of them (`includes/dashboard/v2/cards/queue.php`). A code read with unit tests (`tests/dashboard_operations_desk_hunt_test.php`).

## What was fixed?
- A refund's wait is counted from its cancellation, not the order date. `pg_dashboard_ops_refund_summary()` returns `waiting_since` (earliest `cancelled_at`, the order date where it is 0 or NULL) beside `oldest`; `pg_dashboard_ops_refund_late()` marks it late after two days. Before, a week-old order cancelled an hour ago turned the card's To refund count and the Next up row red while its row said "1 hour ago".
- `oldest` (earliest order date) still starts the orders list's date range in the "more waiting" links, since that list filters on the order date.
- The card's To ship lane counts orders and draws one row per recipient. Its "All Orders" link now shows while an order is in no row (`pg_dashboard_v2_ops_ship_orders_shown()`, the lane's `$shown`). Before, 3 orders with one going to two addresses filled the three rows with two orders and gave no link to the third.
- An unpaid bank transfer (`Offline Payment`, `paid_at` 0) no longer waits to ship until its payment is marked (`dashboard-ops-ship-paid-only.md`).
- The old widget's "All Orders" under the parcels opened `view_orders.php?reset=true` (the last month of every order). It now opens the unshipped filter over the lane's 30 days, as the card does (`pg_dashboard_ops_shipping_list_url()`).

## What read clean?
- Gates: widget 9 and the card's `shop` gate are the same (Commerce on; role < 3 or `manage_ecommerce`); the ship lane needs shipping on, the refund lane `orders.refund_status`.
- To ship: only `complete`/`exported` online orders, so cancelled orders and counter sales are out; digital lines carry `ship_to_id` 0 and never count; partial shipments count what is left; save-for-later lines are left out. Value in base (`pg_order_base_sql()`).
- To refund: the three waiting states, as the orders list's Refund Pending filter and its strip sum; rows in the order's charged currency, sum in base (`commerce/refund-amounts-base-currency.md`). Rows open `view_order.php` of the order.
- Out of stock: `out_of_stock = '1'` without the bin, the products list's own filter (`pg_product_out_of_stock_where()`); running low only with a threshold, from tracked stock. Rows open `edit_product.php`.
- Labels through `lang()`, numbers through `pg_format_number()`, names and titles escaped in the widget (`h()`) and written as text in the card. A failed query reads as zero rows.

## What was left?
- Marketplace orders are not in the To ship lane (`orders.type = 'online'`): their recipient rows are written with `complete` 0 and their shipped quantity is never written back, so they would wait for ever. The orders list's unshipped filter with type "any" still lists them, and local orders with shippable lines, so the list behind "All Orders" can hold more orders than the lane counts.

Related: docs/memory/ui/dashboard-ops-ship-paid-only.md, docs/memory/ui/dashboard-v2-shop-cards.md, docs/memory/ui/dashboard-v2-queue-card.md, docs/memory/commerce/refund-amounts-base-currency.md
