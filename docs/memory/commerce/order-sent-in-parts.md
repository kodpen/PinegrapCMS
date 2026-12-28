---
name: order-sent-in-parts
description: When an address is announced as delivered (ship_tos.delivered_told_at): goods in two parts, the rest refunded, Mark as delivered, a spare part sent later, the return period, cash on delivery
module: units_to_send, delivery_told
---

## When is an address announced as delivered?
- Once, when its last goods arrived. `ship_tos.delivered_told_at` keeps that time (`decisions-made-schema-112.md`), 0 while it was not announced; the write that changes it from 0 announces (`pg_delivery_told_settle()`, `includes/fn/delivery_told.php`).
- `pg_delivery_told_waits()`: every numbered parcel arrived, no unit is left to send by `pg_units_to_send()`. A parcel back at the sender waits until one sent after it arrives (`pg_shipment_made_good()`). An order cancelled or refunded in full waits for nothing. A date typed where nothing is recorded as sent says that all arrived.
- Symptom before: the first tracked parcel told the customer "your order has been delivered" while the table was in the workshop.

## What of a line short of stock?
- 36 of 60 left with the first number (`parcel-carries-what-is-here.md`): a second number typed alone leaves 24 unsent, so nothing is announced until the shipped quantity is typed. Typed after the arrival, "Mark as delivered" or a delivery date says it.

## What when the rest is refunded or cancelled?
- `pg_delivery_told_order()` (refund, return refund, cancellation, lines a marketplace dropped) keeps the last arrival's time: `order.delivered` goes to webhooks and flows, marked `untold`, no message to the customer. A restore takes the time back while goods are waited for.
- A refund typed as an amount names no line: View Order says why the address waits and offers "Mark as delivered" (`pg_delivery_told_card()`). Same event, no message; emptying the delivery date takes it back.

## Who reads it?
- `pg_delivery_told()`: the return period (`pg_return_delivery_state()`), My Account's timeline, the API's and storefront's order, `pg_shipment_correction_state()`, `pg_shipment_later_read()`. A list reads the column in its query.
- Cash on delivery is owed from it (architect, `decisions-made-product-359.md`): `pg_delivery_told_order_sql()`, the latest of the order's addresses; without it from the parcels.
- The Shipped / Delivered pill, filters, dashboard box, delivery tower and marketplace privacy rule read the parcels.

## How long may the customer return?
- From `delivered_told_at`, whatever is sent later. While a unit is to send, or a parcel of the last 60 days is on its way beside one that arrived, it is estimated from today or the promised day, whichever is later (`pg_return_dates_part_sent()`).
- An address without the time reads its parcels and dates (`order-returns-after-a-repair.md`).

## What of a parcel sent after the time, and of a correction?
- It arrives in silence. A delivery date typed while it is on the address is about it.
- A corrected day moves the time, an emptied one clears it (`pg_delivery_told_corrected()`): the next arrival announces again.
- For goods sent without a tracking number a new delivery date is read as a correction in the buyer's favour.

## What did the upgrade fill?
- An address whose parcels all arrived, nothing to send, no gap of over 60 days between parcels: its last arrival. The others stay 0 and read as before (`decisions-made-schema-113.md`): the period would end before the rest came, or a repair reopen an old sale.

## What does a carrier's "delivered" say of the other parcels?
- Nothing: `pg_shipment_tracking_apply()` names the parcel. A date typed by staff stamps them all.

Tests: `tests/delivery_told_test.php`, `tests/order_sent_in_parts_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/shipment-write-path.md, docs/memory/commerce/order-withdrawal-deadline.md
