---
name: legal-documents-hunt
description: Checkout legal documents hunt (2026-12-17): the only payment method on the document page, a market order's amounts converted twice; what read clean, what is left
module: legal_documents
---

## What did the hunt fix?
- The cart document page's drawn snapshot (`pg_legal_document_form_snapshot()`) read the payment method only from a ticked choice. A checkout with one method draws it as a hidden `payment_method` field (designer express order, payment step), so a document opened by a modified click or without the script named no payment method. Now the hidden field's value counts when the page offers no choice; a ticked choice always wins; an empty hidden field (the classic checkout's) names none.
- `pg_legal_documents_for_order()` printed amounts with `prepare_price_for_output()` outside an order display. A cart or order kept in a market's currency holds its amounts in that currency, so the cart document page, the copy kept at submit and the copy a payment service's message keeps converted them by the market's rate again (the symptom #12360 fixed on the cart pages). It now runs `pg_order_display_begin($order_id)` around the values, as the receipt does.
- Tests: `tests/legal_documents_hunt_test.php`.

## What read clean?
- The server check in `submit_order.php` (`pg_legal_document_ticked()` per type, only while the switch is on) and the acceptance it keeps (`legal_acceptance` JSON, `pg_order_complete()` types) read the same rule.
- One store per order: `pg_order_complete()` stores only when its compare-and-set completed the order, so two completions never both write.
- `legal_document.php`: type checked against `pg_legal_document_labels()`, kept copies behind `pg_legal_document_may_view()`, cart page only for the session's own cart, posted values only with the session token, `no-store`.
- Template rendering escapes every value and never rescans an inserted value; amounts are `round()`ed minor units; the visitor's address is `waf_client_ip()` on both paths.

## What is left?
- A payment service's message completes the order in the site's default language: the kept copy uses the built-in template of that language, not the one the visitor read on `/en/…`. Orders keep no language; fixing it needs one kept (for example in `legal_acceptance`) and a way to render in it, a decision beyond a hunt.

Related: docs/memory/commerce/order-legal-documents.md, docs/memory/commerce/checkout-legal-checkboxes.md, docs/memory/commerce/market-cart.md
