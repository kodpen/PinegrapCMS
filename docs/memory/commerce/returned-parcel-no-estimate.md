---
name: returned-parcel-no-estimate
description: What the designed Order View says of a parcel the carrier brings back: no estimated delivery, a "Returned to sender" step; one address of several; which other pages name no estimate
module: shipping, widgets_lists_order
---

## What does the buyer read when a parcel comes back?
- An address whose every parcel has the status `returned` (`pg_shipment_parcels_returned()`, the rule of View Order's pill) gives the timeline no estimated delivery. It is a step of its own, "Returned to sender", on the day the carrier said so (`status_at`).
- Every address returned: one such step, no delivery step. Some returned: each returned address has its step with the recipient's name under it, and Estimated delivery or Delivered speaks for the others alone.
- Delivered no longer waits for a returned parcel; its note still counts all: "1 of 2 parcels delivered".
- The recipient's own dates (`__arrival_date`, labelled "Estimated delivery date", and `__shipping_delivered_date`) print empty for a returned address (`pg_sw_order_returned_recipient()`).
- A cancelled order keeps the step though its estimates go (`pg_sw_order_steps_settled()`).

## Why is the step of the kind "delivered", marked as an estimate?
- Sites keep the timeline in their own design, with an icon for each kind it knew when it was made. A new kind would stand there without an icon; this one draws the grey box (`pg_sw_order_returned_step()`).

## Which symptom did it fix?
- `pg_shipment_timeline_steps()` was given the parcels' dates and not their status, so the page went on naming a delivery day while the carrier was bringing the parcel back (#19403).

## Which other places were read?
- The classic order page and My Account print the arrival date the buyer asked for, Track Your Shipment the parcel's status, the shipment e-mails the numbers: none names an estimate. The API gives the stored `delivery_date` beside each parcel's status.

## What stays open?
- An address with one parcel returned and another delivered or on its way reads as before, as on View Order.

Test: `tests/shipment_timeline_test.php`.

Related: docs/memory/commerce/order-shipped-from-facts.md, docs/memory/commerce/order-view-timeline-invoice-card.md
