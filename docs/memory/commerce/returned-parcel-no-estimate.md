---
name: returned-parcel-no-estimate
description: What the buyer's order pages say of a parcel the carrier brings back: no estimated delivery, "Returned to sender"; one address of several, the order's timeline
module: shipping
---

## What does the buyer read when a parcel comes back?
- The order view's timeline names no estimated delivery for an address whose every parcel has the status `returned`; when every address of the order is so, it says "Returned to sender", the words of View Order and All Orders.
- With one address returned and another on its way, the estimate is the other address's alone.

## Which symptom did it fix?
- `pg_shipment_timeline_steps()` was given the parcels' dates and not their status, so the page went on naming the day a parcel would arrive while the carrier was bringing it back (#19403).

Related: docs/memory/commerce/order-shipped-from-facts.md, docs/memory/commerce/order-view-timeline-invoice-card.md
