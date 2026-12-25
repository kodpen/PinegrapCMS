---
name: order-sent-in-parts
description: When an address is announced as delivered (ship_tos.delivered_told_at): goods in two parts, the rest refunded, Mark as delivered, a spare part sent later, the return period
module: units_to_send, delivery_told
---

## When is an address announced as delivered?
- Once, when its last goods arrived. `ship_tos.delivered_told_at` keeps that time (`decisions-made-schema-112.md`), 0 while it was not announced; the write that changes it from 0 announces (`pg_delivery_told_settle()`, `includes/fn/delivery_told.php`).
- `pg_delivery_told_waits()` is the rule: every numbered parcel arrived, and no unit is left to send by `pg_units_to_send()` (`units-to-send.md`). A parcel back at the sender waits for one recorded after it. An order cancelled or refunded in full waits for nothing. A delivery date typed where nothing is recorded as sent says that all of it arrived.
- Symptom before: the first tracked parcel told the customer "your order has been delivered" and asked for a score while the table was in the workshop.

## What when the rest is refunded or cancelled after the first part arrived?
- `pg_delivery_told_order()` (refund, return refund, cancellation) keeps the last arrival's time: `order.delivered` goes to webhooks and flows with that day, marked `untold`, no message to the customer. A restore of the order takes the time back while goods are waited for.
- A refund typed as an amount names no line, so the address goes on waiting. View Order says why and offers "Mark as delivered" (`pg_delivery_told_card()`), also for a parcel that came back. Same event, no message; emptying the delivery date takes it back.

## Who reads it?
- `pg_delivery_told()`, one function: the return period (`pg_return_delivery_state()`: returns screens, customer's returns, API returns, withdrawal date), My Account's timeline, the API's `shipments[].delivered_at`, `pg_shipment_correction_state()` (waiting e-mails and survey of a delivery taken back), `pg_shipment_later_read()`. The survey follows the event; the review request follows the shipment.
- The Shipped / Delivered pill, the quick filters, the dashboard's box and cash owed on delivery read the parcels themselves: a spare part on its way shows Shipped, and its arrival moves the day the cash is owed from.

## How long may the customer return?
- The period runs from `delivered_told_at`, whatever is sent later. While a unit is to send, or a parcel recorded in the last 60 days is on its way beside one that arrived, it is estimated from today or the promised day, whichever is later (`pg_return_dates_part_sent()`).
- Symptom before: goods of 2 December closed on the 16th, and a spare part of the 22nd opened the period until 5 January.
- An address without the time (older, or its goods' arrival unknown) reads its parcels and dates (`order-returns-after-a-repair.md`).

## What of a parcel sent after the time, and of a correction?
- It arrives in silence. A delivery date typed while it is on the address is about it.
- A corrected day moves the time, an emptied one clears it (`pg_delivery_told_corrected()`): the next arrival announces again. On goods without any number a new day is always read as a correction.

## What did the upgrade fill?
- An address whose parcels all arrived, with nothing to send and no gap of over 60 days between its parcels: its last arrival. The others stay 0 and read as before (`decisions-made-schema-112.md`); a part still to come is announced when it arrives. There a parcel after such a gap stays a later one (`pg_shipment_later_ids()`).

## What does a carrier's "delivered" say of the address's other parcels?
- Nothing: `pg_shipment_tracking_apply()` names the parcel. A date typed by staff stamps them all.

Tests: `tests/delivery_told_test.php`, `tests/order_sent_in_parts_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/shipment-write-path.md, docs/memory/commerce/order-withdrawal-deadline.md
