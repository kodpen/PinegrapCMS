---
name: left-the-shop-counted-once
description: What a pack closed short left out, or a refund made before the parcel left, is not counted as sent: Mark as shipped pressed for a part and again for the rest; a tracking number typed alone
module: shipping_import, units_to_send
---

## What does "Mark as shipped" count of a pack closed short?
- What the pack holds: the pieces it left out stay to send, as with the tracking number file and `POST /orders/{id}/shipment` (#20741).

## What does a tracking number typed alone count of a refunded line?
- A unit refunded before the parcel was recorded never left; one refunded after it did (#20747).

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/order-mark-shipped.md, docs/memory/commerce/pick-pack-refunded.md
