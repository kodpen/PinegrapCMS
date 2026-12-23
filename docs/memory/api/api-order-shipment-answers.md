---
name: api-order-shipment-answers
description: answers on each shipment of the API's Order (GET /orders/{id}, MCP orders_get, #18732): what the buyer wrote on the shipping form, a gift note among them, in the shape of a line's answers
module: recipient_answers
---

## Does the API's order carry the gift note?
- Yes, on the shipment it belongs to: each `shipments[]` row of `GET /orders/{id}` has `answers`, the shipping form (the shipping address page's custom form) as filled in for that address; an empty list when nothing was written. Before #18732 only a product form's answers were read, so a warehouse program could not know that a note existed.
- There is no list on the order itself: an answer belongs to a shipment (architect, 2026-12-23).
- The right is that of reading the order (`orders:read`).

## Which shape has an answer?
- That of a line's `answers` (docs/memory/commerce/product-form-upload-api-csv-completion.md): `unit`, `field_id`, `name`, `label`, `value`, `file`.

Related: docs/memory/commerce/gift-for-another-hunt.md, docs/memory/api/api-order-money-fields.md
