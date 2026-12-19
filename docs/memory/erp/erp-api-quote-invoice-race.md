---
name: erp-api-quote-invoice-race
description: POST /erp/quotes/{id}/invoice answers 409 quote_not_invoiceable for a quote invoiced, rejected or cancelled before the call or while it waits for the row lock (#16717, #16747)
---

## What does the quote's conversion answer for a quote it cannot invoice?
- 409 `quote_not_invoiceable` for every state other than open, expired or accepted. Invoiced: "The quote has already become an invoice." Rejected or cancelled: "A rejected or cancelled quote is not invoiced. Open it again first."
- The route's description in `includes/erp/api.php` promises the same.

## Where is the state asked?
- Twice in `erp_api_quotes_invoice()`: before the conversion, and again on the row read back after a refused `erp_quote_to_invoice()` (another request changed it while this one waited for the row lock).
- Both go through `erp_api_quote_invoice_refusal($state)` ('' when the quote is invoiced, else the message), so the two answers cannot drift.

## What was wrong before?
- #16717 mapped only `invoiced` read back to 409. A quote rejected or cancelled between the handler's check and the lock fell through to `api_fail_validation()`: 422 `validation_failed` on `id` (#16747).

## What still answers 422?
- A refused conversion whose state read back is still invoiceable: the writer's message on `id`, a stored line's fault as "The quote cannot become an invoice. On the quote: Line 2 …" (`erp_api_document_line_message()`).

## Tests?
- `tests/erp_api_documents_hunt_test.php`, `test_erp_api_documents_quote_not_invoiceable_states`.
