---
name: dashboard-ops-ship-paid-only
description: The Operations Desk's To ship lane leaves out an unpaid bank transfer (Offline Payment, paid_at 0) until its payment is marked, but keeps an unpaid cash-on-delivery order; where the condition lives
---

## Does an unpaid bank transfer wait to ship?
- No. An `Offline Payment` order with `orders.paid_at` 0 is in neither the To ship count nor its rows: the old dashboard's Operations Desk (widget 9), the new dashboard's Operations Desk card and the Next up card's "orders not shipped" row.
- Once its payment is marked (`pg_order_mark_paid()` sets `paid_at`) it goes in. It stays in the Orders list as before.
- Owner (2026-12-19): an order is not packed before its money arrives.

## Where is the condition?
- `pg_dashboard_ops_shipping_paid_sql($paid_known, $cod_on, $on_account_known)` (pure; the wait itself is `pg_order_payment_waits_sql()` in `includes/fn/order_list.php`, which the pick waves, Pack and the orders list read too) in `includes/dashboard/widgets/widget_9.php`, added by `pg_dashboard_ops_shipping_scope()`. The count (`pg_dashboard_ops_shipping_summary()`), the rows (`pg_dashboard_ops_shipments()`) and Next up all read that scope, so they cannot drift.
- The lane's "All Orders" link shows from that count and those rows (`pg_dashboard_v2_ops_ship_orders_shown()` on the card, one row over the cap on the widget), so it follows the same set.
- Without the `paid_at` column (a site before 2026.4.4) nothing is known to be unpaid and nothing is left out.
- Test: `tests/dashboard_operations_desk_hunt_test.php` runs the condition on an in-memory SQLite table, event on and off.

## What of the other payments?
- A card nobody has charged waits too (`pg_order_card_uncharged_sql()`, `commerce/card-to-be-charged.md`); before, it counted as waiting to ship.
- A card a gateway charged, a PayPal Checkout or Stripe payment still pending, a gift-card short: they count as waiting to ship. The decision named bank transfers only.
- An unpaid cash-on-delivery order (`pg_order_is_cod()`: the SMS Messages card's `cod_code` event on, not on the ERP account) stays in To ship: it is paid at the door (`commerce/cash-on-delivery.md`, PR #16918). An unpaid order on the ERP account still waits. With the event off, the bank-transfer rule above holds exactly.
- Architect (2026-12-19, agent channel message 4374): the lane reads the one COD rule; nothing is marked on the order, so switching the event changes how waiting orders count.
- The orders list's To ship pill (`pg_order_list_quick_sql()`) keeps an unpaid COD order as the lane does, and leaves out every other order awaiting payment: a payment still pending and a gift-card short too, which the lane counts (`commerce/cash-on-delivery-pick-pack.md`). The unshipped filter behind "All Orders" still lists an unpaid transfer, so that list can hold more than the lane counts.

Related: docs/memory/ui/dashboard-operations-desk-hunt.md, docs/memory/ui/dashboard-v2-ops-card.md, docs/memory/ui/dashboard-v2-queue-card.md
