---
name: api-order-shipment-notice
description: POST /orders/{id}/shipment's refusals (cancelled, basket) and customer_notice, what the customer hears of the call (email, flow, none, marketplace, not_requested), and why notify mails on every call
module: order_ship_mark
---

## Which orders does it refuse?
- `api_orders_ship_refusal()`: 409 `order_cancelled` for a cancelled order, 409 `order_incomplete` for a basket (status incomplete), before anything is written or rehearsed.
- A basket was taken until PR #12557: the call wrote its parcels and, with `notify`, mailed its owner that an order never placed had shipped. View Order draws no shipping fields for it and "Mark Shipped Selected" skips it.

## What does customer_notice say?
- On the answer (`OrderShipment`) and on a dry run's detail, from `api_orders_ship_notice()`: `not_requested` unless `notify` is true; `marketplace` for a marketplace order (`pg_order_cancellation_mails_customer()`); else by `pg_order_shipped_mail_status()`: `email` (ready), `flow`, `none` (no shipping e-mail set up, or the order has no address to send it to: `pg_order_ship_mail_address()`).
- The same states as View Order's line under "Mark as shipped" (`commerce/order-mark-shipped.md`), so a client can say whether the customer was told.

## Does a repeated call mail again?
- Yes: `notify` true sets the address's `shipped` flag, and `update_order()` then mails whatever the numbers did. The `notify` description says so: send it only on the call that records the shipment. Making a repeat silent would be a behaviour change, not made here.

Test: `tests/api_orders_ship_test.php`.

Related: docs/memory/commerce/shipment-api-fields.md, docs/memory/commerce/order-mark-shipped.md
