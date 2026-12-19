---
name: dashboard-ops-ship-paid-only
description: The Operations Desk's To ship lane leaves out an unpaid bank transfer (Offline Payment, paid_at 0) until its payment is marked; where the condition lives, what stays as before
---

## Does an unpaid bank transfer wait to ship?
- No. An `Offline Payment` order with `orders.paid_at` 0 is in neither the To ship count nor its rows: the old dashboard's Operations Desk (widget 9), the new dashboard's Operations Desk card and the Next up card's "orders not shipped" row.
- Once its payment is marked (`pg_order_mark_paid()` sets `paid_at`) it goes in. It stays in the Orders list as before.
- Owner (2026-12-19): an order is not packed before its money arrives.

## Where is the condition?
- `pg_dashboard_ops_shipping_paid_sql($paid_known)` (pure) in `includes/dashboard/widgets/widget_9.php`, added by `pg_dashboard_ops_shipping_scope()`. The count (`pg_dashboard_ops_shipping_summary()`), the rows (`pg_dashboard_ops_shipments()`) and Next up all read that scope, so they cannot drift.
- The lane's "All Orders" link shows from that count and those rows (`pg_dashboard_v2_ops_ship_orders_shown()` on the card, one row over the cap on the widget), so it follows the same set.
- Without the `paid_at` column (a site before 2026.4.4) nothing is known to be unpaid and nothing is left out.
- Test: `tests/dashboard_operations_desk_hunt_test.php` runs the condition on an in-memory SQLite table.

## What stays as before?
- A card, a PayPal Checkout or Stripe payment still pending, a gift-card short: they count as waiting to ship. The decision named bank transfers only.
- Cash on delivery has no method of its own: it is an `Offline Payment` order with the SMS COD code (#2670), no mark on the row, so it waits here too until marked paid. Applied as written (decision message 4318); a real COD method would be kept in by its own value in `pg_dashboard_ops_shipping_paid_sql()`. No mark or column is added.
- The orders list's To ship pill (`pg_order_list_quick_sql()`) leaves out every order awaiting payment, those included; the unshipped filter behind "All Orders" still lists an unpaid transfer, so that list can hold more than the lane counts.

Related: docs/memory/ui/dashboard-operations-desk-hunt.md, docs/memory/ui/dashboard-v2-shop-cards.md, docs/memory/ui/dashboard-v2-queue-card.md
