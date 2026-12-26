---
name: order-legal-documents-writers
description: Which orders keep legal document copies (checkout, payment message) and which none (form fee, deposit, renewal, API, counter, marketplace); what every door writes into legal_acceptance
module: order_completion
---

## Who writes order_documents rows?
- Only `pg_order_complete()` calls `pg_legal_documents_store()`. Its callers: the checkout (`submit_order.php`, the types the visitor ticked) and a payment service's message (`pg_order_complete_from_payment()`, the types `orders.legal_acceptance` holds).
- Every type is kept accepted or not, so the order shows what was in front of the customer (order-legal-documents.md).

## Does a subscription renewal keep copies?
- No (#10666). `pg_subscription_renewal_order_write()` passes `'renewal' => true` in the context; `pg_order_complete_keeps_legal_documents()` reads it and the store is skipped. No checkout showed a renewal any document; the first order's copies stand.
- Without rows the order screen's Legal Documents card, the receipt's attachments and `GET /orders/{id}/documents` are empty by themselves.
- Symptom fixed: every renewal showed both documents in red as "Not accepted" and mailed copies "kept with the order without being accepted".
- Not retroactive: rows written before #10666 stay. Decision: decisions-made-product-83.md.

## And the other ways an order is made?
- A form's fee and a booking's deposit show no document, so their order says `"shown": false` in every language of the site and the payment message keeps and mails no copy. Before, the order of a page in the site's own language left the column empty, and its payment mailed both documents as accepted. Whether such a page should show the documents is an open question for the owner.
- The API's POST /orders and the counter sale (`includes/fn/local_order.php`) and marketplace imports do not call `pg_order_complete()`, so they keep no copies.

## What does every door write into orders.legal_acceptance?
- Without a checkout (fee, deposit, a submission typed in by staff, renewal, counter sale, API, marketplace): `pg_order_no_document_shown_json()`, no type and `"shown": false`.
- The checkout: at the redirect to a payment service; finished without one, at its completion (`pg_order_complete_keep_language()`), the accepted types. A row that says none was shown takes the types a later checkout had accepted. `"source":"panel"`: staff ticked (order-documents-given-by-staff.md).
- A door that opens a cart (`initialize_order()`, "order again", `pg_local_order_open()`) writes nothing: the door that completes it does.
- `pg_lang` is null where nothing wrote the column before: read as the site's own language, and an e-mail about no order goes on to the account's language (`../core/outside-mails-language.md`).
- `tests/order_says_documents_shown_test.php` finds the doors in the source; a new one fails until it is listed with what it writes.

## What is the known limit?
- A NULL `orders.legal_acceptance` is read as preinfo and contract accepted, kvkk not (#3001, decisions-made-schema-3.md); NULL is now only an order made before every door wrote the column (they stay as they are) or an erased person's.
- Since #17085 every redirect writes the column; with the documents and KVKK off it holds `"shown": false` and no type, and the payment message keeps no copies for it (`pg_order_complete_keeps_legal_documents()`), so an order at the payment service when the store switches the documents on no longer keeps copies as accepted. Orders redirected before #17085 keep the old limit (decisions-made-product-83.md).
