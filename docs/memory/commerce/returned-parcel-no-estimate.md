---
name: returned-parcel-no-estimate
description: What the designed Order View says of a parcel the carrier brings back: no estimated delivery, a "Returned to sender" step; one address of several; which other pages name no estimate
module: shipping, widgets_lists_order
---

## What does the buyer read when a parcel comes back?
- An address whose every parcel has the status `returned` (`pg_shipment_parcels_returned()`, the rule of View Order's pill) gives the timeline no estimated delivery. It is a step of its own, "Returned to sender", on the day the carrier said so (`status_at`).
- Every address returned: one such step, no delivery step. Some returned: each returned address has its step with the recipient's name under it, and Estimated delivery or Delivered speaks for the others alone.
- Delivered no longer waits for a returned parcel; its note still counts all: "1 of 2 parcels delivered".
- The recipient's own dates follow the same rule (`pg_sw_order_recipient_days()`): `__arrival_date`, labelled "Estimated delivery date", prints while something is on its way or left to ship; `__shipping_delivered_date`, "Delivered date", prints the day the last parcel arrived, else nothing. It printed the stored `delivery_date`, which is the checkout's estimate.
- A cancelled order keeps the step though its estimates go (`pg_sw_order_steps_settled()`).

## What if only one parcel of an address comes back?
- `pg_shipment_address_progress()` is the one rule: what is still on its way, or left to ship, speaks. With a parcel on its way the estimate stays; with one returned and the other delivered there is no estimate, and Delivered stands on the day the other arrived ("1 of 2 parcels delivered").
- There is no "Returned to sender" step then, as View Order's pill reads "Shipped". Was the second one sent after the first came back, it made that good: no "1 of 2" and the pill reads Delivered (`parcel-not-collected-hunt.md`).
- An address whose parcels have all arrived gives the order no estimate: Estimated delivery is the earliest day of the addresses still waiting.

## Why is the step of the kind "delivered", marked as an estimate?
- Sites keep the timeline in their own design, with an icon for each kind it knew when it was made. A new kind would stand there without an icon; this one draws the grey box (`pg_sw_order_returned_step()`).

## Which symptom did it fix?
- `pg_shipment_timeline_steps()` was given the parcels' dates and not their status, so the page went on naming a delivery day while the carrier was bringing the parcel back (#19403).

- The storefront API's order (`GET /storefront/customer/orders/{number}`) answered 500 while an address had no parcel or something was held back: `pg_shipment_address_progress()` called `pg_shipment_estimate_passed()` without loading `shipment_returned.php`. It loads the file itself now (#21255); the Order View widget and its e-mail had it from `pg_shipment_timeline_steps()`.

## Which other places were read?
- The classic order page and My Account print the arrival date the buyer asked for, Track Your Shipment the parcel's status, the shipment e-mails the numbers: none names an estimate. The API gives the stored `delivery_date` beside each parcel's status.

Tests: `tests/shipment_timeline_test.php`, `tests/shipment_progress_alone_test.php` (a process of its own).

Related: docs/memory/commerce/order-shipped-from-facts.md, docs/memory/commerce/order-view-timeline-invoice-card.md
