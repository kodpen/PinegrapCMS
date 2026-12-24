---
name: order-shipped-from-facts
description: When an order reads Shipped, Partially shipped or Delivered to staff (pills, quick filters, menu count, Shipping Report): parcels and shipped quantities, never the ship or delivery date
module: order_view, order_list
---

## When does an address read Shipped, Partially shipped or Delivered?
- Shipped: it has a numbered parcel, or the shipped quantity of every line is full. A line with no shipped quantity typed is not full.
- Partially shipped: no parcel, and a shipped quantity above zero. The order stays under "To ship".
- Delivered: every parcel of it is delivered and no quantity is left to ship: a line that keeps a shipped quantity below its own holds it at Shipped. A line with none typed went with the parcel, as on the customer's timeline.
- Returned to sender: every parcel came back (#19390).
- Architect (2026-12-24): a date alone makes nothing. `ship_tos.ship_date` and `delivery_date` start as checkout's estimates, staff type real days into the same columns, and nothing tells the two apart.

## Which symptom did it fix?
- With no handling or transit time set, a bank transfer order placed today read "Delivered" beside "Awaiting bank transfer" and was missing from "To ship" (#19046); with a transit time the order turned Shipped, then Delivered, by itself on the estimated days.

## What of an order where staff typed only a date?
- It is back under "To ship", as the dashboard counted it. A delivery date saved on an address with a parcel still reaches the parcel (`order-changed-by-shop-hunt.md`), and the parcel makes it Delivered.
- An address with no parcel has no way to read Delivered: a shop that brings its orders itself stays at Shipped.

## Where is the rule?
- One order: `pg_order_view_address_shipping()` (`includes/fn/order_view.php`). In SQL: `pg_order_list_quick_sql()` (`includes/fn/order_list.php`), read by the quick filters, the menu's Orders count and the search in the Shipping column (`pg_order_page_list_pill_search()`). `tests/order_list_quick_test.php` holds the two equal.
- Units of a line, for the Shipping Report's Shipped and Unshipped: `pg_order_line_shipped_units()` and `pg_order_line_shipped_units_sql()`: the shipped quantity where one was typed, else all of it once its address has a parcel.

## Who still reads something else?
- By `ship_date` up to today: `erp_order_shipment()` (the invoice's shipment date) and `pg_return_goods_left()` (whether a return can be asked for).
- By quantities alone, a parcel not looked at: the dashboard's not shipped figures, the daily digest and the advanced filter "Shipping Status". An address with a number and no quantity typed is Shipped on its pill and not shipped there.

Related: docs/memory/commerce/orders-list-quick-filters.md, docs/memory/commerce/order-screen-head.md, docs/memory/commerce/shipping-report.md, docs/memory/commerce/shipping-today.md
