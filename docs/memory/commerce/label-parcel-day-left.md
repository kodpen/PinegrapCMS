---
name: label-parcel-day-left
description: The day a parcel with a shipping label bought here left the shop: the carrier's first report on it, not the purchase; which parcels keep the moment they were bought
module: shipping
---

## Which day did a parcel with a label bought here leave?
- The day of the carrier's first report on it. `pg_shipment_record()` (`includes/fn/shipping.php`) moves `shipping_tracking_numbers.shipped_at` from the purchase to `status_at` when the parcel's status leaves `created`, never to a time before the label was made.
- A label alone is no parcel that left (`units-to-send.md`), so until that report the moment in `shipped_at` is only when the label was bought.
- The invoice's day of dispatch and the delivery scorecard read the column, so they follow.
- The customer's timeline, the API's and the webhooks' `parcels[].shipped_at` and the guest's parcel lookup give no time (null) before that report, unless units of the address were marked as shipped (`pg_shipment_rows_told()`). Before, they gave the purchase as the day it was sent.

## Which parcels keep their time?
- One whose `shipped_at` is no longer its `created_at`: a ship date typed by staff said when it left (`order-changed-by-shop-hunt.md`), or an earlier report did. A delivery taken back and reported again does not move it either.
- One of another source: a number typed by staff, from a file, the API, ShipWorks or a marketplace left when it was recorded. An uploaded file that names a label's number says so itself (`shipping-import-bought-label.md`).
- One the carrier reports first as delivered or as returned: nobody said when it was picked up, so the purchase stays.
- Parcels that had moved before this rule: the pick-up time was not kept.

## What was the fault?
- A label bought on Monday and picked up on Thursday gave the invoice Monday as its day of dispatch, and the scorecard three more days in transit.

Related: docs/memory/commerce/shipment-write-path.md, docs/memory/erp/erp-shipment-date-from-facts.md, docs/memory/commerce/delivery-tower-scorecard.md
