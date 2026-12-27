---
name: api-order-shipment-answers
description: answers on each shipment of the API's Order (GET /orders/{id}, MCP orders_get, #18732): what the buyer wrote on the shipping form, a gift note among them, in the shape of a line's answers
module: recipient_answers
---

## Does the API's order carry the gift note?
- Yes, on the shipment it belongs to: each `shipments[]` row has `answers`, the shipping form (the shipping address page's custom form) as filled in for that address; an empty list when nothing was written. Before #18732 only a product form's answers were read, so a warehouse program could not know that a note existed.
- There is no list on the order itself: an answer belongs to a shipment (architect, 2026-12-23).
- The right is that of reading the order (`orders:read`).

## Which answers of the API have it?
- Every one that gives shipments, all through `api_order_shipments()`: `GET /orders/{id}` and its MCP tool, `POST /orders/{id}/shipment`. `GET /orders` gives no shipments, so no answers; the addresses alone when `fields` names `delivery_addresses` (`api-fields-parameter.md`).

## Which shape has an answer?
- That of a line's `answers` (docs/memory/commerce/product-form-upload-api-csv-completion.md), declared once in `api_order_answer_schema()`. `unit` is always 1 and `file` always null: the form is filled in once per address and takes no upload.
- The form stores a row for a field left empty; `api_order_shipment_answers_present()` leaves it out. A line's `answers` do list an empty field, with `value` "".
- `label` is null once the field is deleted, `name` stays. A rich text answer is given as its markup, as on a line, with `{path}` in its links and pictures filled with the site's address (`api_order_answer_out()`, #20020).
- The rows come from `pg_recipient_answers_rows()`, the reader of the packing slip, once per address.

Tests: `tests/api_order_shipment_answers_test.php`. Related: docs/memory/commerce/gift-for-another-hunt.md, docs/memory/api/api-order-money-fields.md
