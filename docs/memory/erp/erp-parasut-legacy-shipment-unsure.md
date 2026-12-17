---
name: erp-parasut-legacy-shipment-unsure
description: View Order › E-Shipment whose POST shipment_documents got no answer: the unsure mark on orders.parasut_shipment_id, the search before the next write, and every reader of the mark (#16005)
module: parasut
---

## What went wrong? (#16005)
- E-Shipment (`_parasut_create_shipment_claimed()`) wrote nothing on the order when `POST shipment_documents` got no answer (timeout, dropped connection) or a 5xx, though Paraşüt may have written the document. The next press wrote a second outgoing document: a second waybill and the stock counted out twice at Paraşüt. `shipment_documents` has no idempotency key; the press lock covers only two presses at once.
