---
name: order-shipped-from-facts
description: When an order reads Shipped, Partially shipped or Delivered, or is To ship: parcels, shipped quantities, refunds by lines, several addresses, never a date; who reads the rule
module: order_view, order_list
---

## When does an address read Shipped, Partially shipped or Delivered?
- A recorded shipped quantity below the line's wins over "has a parcel".
- Partially shipped: units are left to ship, and a numbered parcel left (a bought label once it moved, `units-to-send.md`) or a shipped quantity is above zero.
- Shipped: nothing is left, by a parcel or by full quantities. A line with nothing typed went with its address's parcel; without one it is left to ship.
- Delivered: every parcel is delivered (one made good aside: `parcel-not-collected-hunt.md`) and no quantity is left to ship; a typed 0 is left (#3574).
- Returned to sender: every parcel came back (#19390), also with units left; the order is then not Shipped.
- Architect (2026-12-24): a date alone makes nothing. `ship_tos.ship_date` and `delivery_date` start as checkout's estimates, staff type real days into them, and nothing tells the two apart.

## When is a partly sent address under "To ship"?
- Without a parcel that left: always. Beside one: while a unit of the rest is in the shop (`pg_units_rest_here_sql()`: `stock_taken` above the sent units, a set by every component; an untracked product unless its pre-order day is ahead). It comes back when the goods come in; till then no quick filter but All holds it, "Shipping Status: Unshipped" does.
- `stock_taken` NULL, a line from before 2026.11.0: not to ship, so no old order comes back.

## What of units refunded before they were sent?
- They are not left to ship, as `pg_units_to_send()` says (`units-to-send.md`): a refund by lines on View Order (`order_refunds.notes`) takes the unsent units; a refunded return takes sent ones first.
- A refund typed as an amount names no line and takes nothing off.

## Which symptom did it fix?
- An unpaid order of today read "Delivered" (#19046), or turned Shipped by itself.
- 36 of 60 went, the address read Shipped and the 24 were on no list.

## What of an order where staff typed only a date?
- It is under "To ship". A delivery date saved on an address with a parcel reaches the parcel (`order-changed-by-shop-hunt.md`), which makes it Delivered.

## Where is the rule?
- One address: `pg_order_view_address_shipping()` (`includes/fn/order_view.php`). `sent` and `refunded` come from `pg_units_to_send()` (#19567); its `to_send` is 0 for an old order with nothing recorded, which "To ship" keeps.
- In SQL: `pg_order_list_quick_sql()` (quick filters, the menu's Orders count, the search in the Shipping column) and `pg_order_line_shipped_units_sql()` (Shipping Report). `tests/order_list_quick_test.php` holds them equal to the pill and to the reader's `sent`.

## What of an order with several addresses?
- To ship while one address is, though another went; the pill says Partially shipped. One refunded whole unsent is not asked.
- `sent` and `unshipped`, two more codes of `pg_order_list_quick_sql()`, ask about the goods without payment or status: the advanced filter "Shipping Status" and the dashboard's Orders card.

## Who else reads it?
- The dashboard (To ship lane, Next up, greeting, pipeline flag), the daily digest and the older-orders line, all by `pg_order_quick_to_ship_sql()` or the same code; an invoice's day of dispatch (`erp/erp-shipment-date-from-facts.md`).
- The Shipping Report; `pg_orders_part_shipped()` for the customer's order page (its Shipped step) and the dashboard's Orders card.

## Why may a return be asked for once the ship date has passed?
- `pg_return_goods_left()` keeps a ship date that has come beside a number or a shipped quantity. Buyers of a shop that records nothing would be refused otherwise.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/orders-list-quick-filters.md, docs/memory/commerce/order-screen-head.md, docs/memory/commerce/shipping-report.md, docs/memory/commerce/shipping-today.md
