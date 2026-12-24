---
name: order-save-ship-lock
description: View Order's Save takes the order's ship mark lock (#19766): what crossed before, which saves wait, the busy sentence, the update_order() callers, one parcel spelled with spaces or hyphens
module: order_ship_mark, order_opened_earlier, shipping
---

## Why does Save on View Order take the ship mark lock?
- Import Tracking Numbers, `POST /orders/{id}/shipment` and "Mark as shipped" read, write and mail an order's parcels under one named lock per order (`pg_order_ship_mark_lock()`). Save read and wrote without it (#19766).
- Symptom: a Save that crossed one of them recorded the same parcel as new a second time, so the customer got two shipping e-mails; or the number Save recorded was not in the list the other had read, and its write removed it.

Related: docs/memory/commerce/order-screen-opened-earlier.md, docs/memory/commerce/shipment-write-path.md, docs/memory/commerce/two-buyers-same-moment-hunt.md
