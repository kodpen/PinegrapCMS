---
name: order-shipped-from-facts
description: When an order reads Shipped, Partially shipped or Delivered to staff (pills, quick filters, menu count, Shipping Report): parcels, shipped quantities, refunds by lines, never a date
module: order_view, order_list
---

## When does an address read Shipped, Partially shipped or Delivered?
- Shipped: it has a numbered parcel that left (a bought label only once it moved, `units-to-send.md`), or every line's shipped quantity is full. Nothing typed is not full, so without one such an address stays under "To ship".
- Partially shipped: no such parcel, and a shipped quantity above zero; still under "To ship".
- Delivered: every parcel is delivered and no quantity is left to ship. A line with nothing typed went with its address's parcel, as on the customer's timeline (#3574); a typed 0 is left to ship.
- Returned to sender: every parcel came back (#19390).
- Architect (2026-12-24): a date alone makes nothing. `ship_tos.ship_date` and `delivery_date` start as checkout's estimates, staff type real days into the same columns, and nothing tells the two apart.

## What of units refunded before they were sent?
- They are not left to ship, as `pg_units_to_send()` says (`units-to-send.md`): a refund by lines on View Order (`order_refunds.notes`) takes the unsent units; one that also came back as a return had been sent. An order with every unit refunded unsent leaves "To ship".
- A refund typed as an amount names no line and takes nothing off. The notes do not say whether the unit had been sent: with 1 of 2 sent and 1 refunded, the unsent one is taken.

## Which symptom did it fix?
- With no handling or transit time set, a bank transfer order placed today read "Delivered" beside "Awaiting bank transfer" and was missing from "To ship" (#19046); with a transit time it turned Shipped, then Delivered, by itself on the estimated days.

## What of an order where staff typed only a date?
- It is under "To ship". A delivery date saved on an address with a parcel reaches the parcel (`order-changed-by-shop-hunt.md`), which makes it Delivered. Checkout's estimate saved unchanged is no arrival (`pg_shipment_delivery_entered()`).
- An address with no parcel that left has no way to read Delivered.

## Where is the rule?
- One address: `pg_order_view_address_shipping()` (`includes/fn/order_view.php`). It works out no units of its own: `sent` and `refunded` come from `pg_units_to_send()` (#19567). Its `to_send` and `known` are not read: they give 0 for an order older than 90 days with nothing recorded, which "To ship" keeps.
- In SQL: `pg_order_list_quick_sql()` (quick filters, the menu's Orders count, the search in the Shipping column) and `pg_order_line_shipped_units_sql()` (Shipping Report). `tests/order_list_quick_test.php` holds them equal to the pill and to the reader's `sent`: a change to the reader's rule changes the SQL with it.

## Who still reads something else?
- `ship_date` up to today: `erp_order_shipment()` and, beside a parcel or a quantity, `pg_return_goods_left()`.
- Quantities alone, no parcel and no refund: the dashboard, the daily digest, the advanced filter "Shipping Status". The Shipping Report takes no refund off.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/orders-list-quick-filters.md, docs/memory/commerce/order-screen-head.md, docs/memory/commerce/shipping-report.md, docs/memory/commerce/shipping-today.md
