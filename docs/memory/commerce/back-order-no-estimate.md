---
name: back-order-no-estimate
description: An address with goods on back order shows no estimated ship or delivery day and says "On back order, ships when it comes in"; what is stored, who reads the empty dates, the requested day
module: pack_line_state, order_completion, widgets_lists_order
---

## Which day does an address with goods on back order show?
- None. Architect (2026-12-29): only that address loses its estimate, the order's other addresses keep theirs; it says "On back order, ships when it comes in" (#23406).
- Before, a moss with stock 0 and "Accept backorders" read "Estimated shipping" on the day of the order and "Estimated delivery" three days later: the method's days counted from today.
- One unit is enough, also beside goods that are here or a pre-order with a day.

## Which function knows?
- `pg_pack_back_order_addresses($ship_to_ids)` (`includes/fn/pack_line_state.php`): the addresses a line's `waits` with no `preorder` day stands in (`pick-pack-line-state.md`). When the goods came in or were sent, the address is no longer one.
- It reads `stock_taken`, so `pg_order_complete()` works the dates out after `pg_order_complete_lines()`: before the lines ran, no address was one and both dates were stored.
- The pre-order days go the other way: `pg_order_complete_preorder_days()` reads them before the lines and hands them in, as they go by the stock that is left. Read after, the buyer of the last piece of a pre-order that came in early got the pre-order's day.

## What is stored?
- `pg_order_complete_ship_dates()` leaves `ship_tos.ship_date` and `delivery_date` at `0000-00-00`, as for a method that knows no days (`shipping-method-no-days-no-estimate.md`). Nothing writes them when the goods come in: staff type a day, or it is sent.
- With a Requested Arrival Date both are stored as before: the ship date counted back from it is the day picking works to. The customer's pages hide it while the address waits.

## What do the customer's pages do?
- The order view's timeline: `pg_shipment_timeline_steps()` takes no estimate from the address (`back_order`), and `pg_sw_order_back_order_steps()` adds a "Shipment" step with the words where the date stands, and the recipient's name when the order goes to several. A part already sent keeps its "Partially shipped". A cancelled order has no such step.
- "Estimated delivery date" and "Ship date" of a recipient, and `estimated_arrival` of the storefront API, are empty. An order placed before is read the same way, whatever dates it holds.
- The older order page and receipt never print an estimate.

## Who reads the empty dates elsewhere?
- Shipping Report: the "No date" column (`shipping-report-no-date.md`). All Orders: "Order Date (without a ship date)" lists them. API, exports, printed order: null or empty. ShipWorks takes the order's date.
- A pick wave counts the handling days from the payment (`pg_pick_waiting_ship_by()`), so goods that came in late are due at once.
- The return period does not need them (`order-withdrawal-deadline.md`).

Tests: `tests/back_order_no_estimate_test.php`.

Related: docs/memory/commerce/order-view-timeline-invoice-card.md, docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/arrived-goods-waiting-orders.md
