---
name: dashboard-ops-ship-paid-only
description: The To ship lane leaves out an unpaid bank transfer (paid_at 0) until its payment is marked, but keeps unpaid orders by cash on delivery or on the ERP account; where the condition lives
---

## Does an unpaid bank transfer wait to ship?
- No. An `Offline Payment` order with `orders.paid_at` 0 is in neither the To ship count nor its rows: the old dashboard's Operations Desk (widget 9), the new dashboard's Operations Desk card and the Next up card's "orders not shipped" row.
- Once its payment is marked (`pg_order_mark_paid()` sets `paid_at`) it goes in. It stays in the Orders list as before.
- Owner (2026-12-19): an order is not packed before its money arrives.
- Owner (2026-12-25), the exception: an order placed on the ERP account is prepared at once, like cash on delivery (`commerce/on-account-order-ships.md`). A bank transfer still waits.

## Where is the condition?
- The lane has none of its own: `pg_dashboard_ops_shipping_scope()` (`includes/dashboard/widgets/widget_9.php`) is the orders list's quick filter "To ship" (`pg_order_quick_to_ship_sql()`, `commerce/order-shipped-from-facts.md`) over 30 days. The count, the rows, Next up, the greeting and the daily digest read it, and "All Orders" opens that filter, so the number is the list's (#20017).
- Before, the lane read the typed quantities alone: an order whose parcel had left with a number, but no quantity, waited for ever, and marketplace orders were left out.
- Units per address: `pg_dashboard_ops_units_to_send()`, by `pg_units_to_send()`.
- Without the `paid_at` column (a site before 2026.4.4) nothing is known to be unpaid and nothing is left out.

## What of the other payments?
- A card nobody has charged (`pg_order_card_uncharged_sql()`, `commerce/card-to-be-charged.md`), a PayPal Checkout or Stripe payment still pending and a gift-card short wait too, as in the list.
- An unpaid cash-on-delivery order (`pg_order_is_cod()`: the SMS Messages card's `cod_code` event on) stays in To ship: it is paid at the door (`commerce/cash-on-delivery.md`, PR #16918). With the event off, the bank-transfer rule above holds exactly.
- An unpaid order on the ERP account stays in To ship too, whatever the event: the account pays it by its due date.
- Architect (2026-12-19, agent channel message 4374): the lane reads the one COD rule; nothing is marked on the order, so switching the event changes how waiting orders count.

Related: docs/memory/ui/dashboard-operations-desk-hunt.md, docs/memory/ui/dashboard-v2-ops-card.md, docs/memory/ui/dashboard-v2-queue-card.md
