---
name: order-sent-in-parts
description: One address whose goods go in two parts (a wardrobe today, the table two weeks later): when Delivered is announced, how long the right to return runs, what one parcel's arrival says of the others
module: units_to_send
---

## When does an address count as sent in part?
- `pg_units_part_sent()` over `pg_units_to_send()`: a unit has left and another is still to send. `pg_ship_to_part_sent($order_id, $ship_to_id)` asks it of one address. The rest refunded by lines before it was sent is not waited for.
- A shop that types tracking numbers alone has an address sent in part only where a line was short of stock (`parcel-carries-what-is-here.md`); one that types a delivery date alone has none.

## When is the order announced as delivered?
- Goods brought without a tracking number: the delivery date of a first part announces nothing (`update_order()` gives `first` false). The delivery date of the last part announces `order.delivered`, with the e-mail, the text message and the survey.
- Symptom before: the customer read "your order has been delivered" and was asked for a score on the day the first piece came.
- With tracking numbers the first arrival still announces, also while a part is unsent, and the later ones are silent: a later parcel may be a spare part, and nothing stored tells whether the first arrival was announced.

## How long may the customer return?
- The 14 days run from the last part. While one is still to send, `pg_return_dates_part_sent()` drops the first part's arrival as the known delivery and estimates from today or the promised delivery date, whichever is later. The order page, View Order, the return screens and the API read it (`order-withdrawal-deadline.md`).
- Symptom before: a parcel that arrived on 2 December ended the period on the 16th, with the table still in the workshop.

## What does a carrier's "delivered" say of the address's other parcels?
- Nothing: `pg_shipment_tracking_apply()` names the parcel, and only that row is stamped. The others go on being asked about, and the order page says "1 of 2 parcels delivered".
- Before, the first arrival marked every parcel of the address delivered, so the second was never followed again.
- A delivery date typed by staff is the address's and still stamps all its parcels.

Test: `tests/order_sent_in_parts_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/shipment-write-path.md, docs/memory/commerce/order-withdrawal-deadline.md
