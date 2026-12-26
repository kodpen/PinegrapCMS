---
name: api-order-shipment-notice
description: POST /orders/{id}/shipment's refusals (cancelled, basket) and customer_notice, what the customer hears of the call (email, flow, none, marketplace, nothing_new, not_requested); a repeat mails nobody
module: order_ship_mark
---

## Which orders does it refuse?
- `api_orders_ship_refusal()`: 409 `order_cancelled` for a cancelled order, 409 `order_incomplete` for a basket (status incomplete), before anything is written or rehearsed.
- A basket was taken until PR #12557: the call wrote its parcels and, with `notify`, mailed its owner that an order never placed had shipped. View Order draws no shipping fields for it and "Mark Shipped Selected" skips it.

## What does customer_notice say?
- On the answer (`OrderShipment`) and on a dry run's detail, from `api_orders_ship_notice()`: `not_requested` unless `notify` is true; `marketplace` for a marketplace order (`pg_order_cancellation_mails_customer()`); `nothing_new` when the call records nothing new; else by `pg_order_shipped_mail_status()`: `email` (ready), `flow`, `none` (no shipping e-mail set up, or the order has no address to send it to: `pg_order_ship_mail_address()`).
- The same states as View Order's line under "Mark as shipped" (`commerce/order-mark-shipped.md`), so a client can say whether the customer was told.

## What does waiting_lines say?
- The lines counted short because the rest is not in the shop: `line_id`, `sent` (the line's shipped quantity now), `waiting`. In the answer and a dry run's detail, empty otherwise (`commerce/parcel-carries-what-is-here.md`).

## Does a repeated call mail again?
- No. `notify` mails only on a call that records something new (`pg_order_ship_report_new()`, read again under the ship mark lock): a number the address lacks, another carrier for one it has, or a bought label whose box counts lines only now. An address without a number: a changed ship date, or the first carrier written into its slot. Until #19521 every call with `notify` mailed.
- A call with nothing new still writes: lines a parcel had not counted are counted without a mail. A `delivery_date` it reports is saved in a second `update_order()` (`api_orders_ship_writes()`), so the delivery e-mail still goes out.

Tests: `tests/api_orders_ship_test.php`, `tests/order_ship_mark_test.php`.

Related: docs/memory/commerce/shipment-api-fields.md, docs/memory/commerce/order-mark-shipped.md
