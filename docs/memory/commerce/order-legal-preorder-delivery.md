---
name: order-legal-preorder-delivery
description: What the shipped contract and pre-information form say about the delivery of a pre-order, the field ^^preorder_delivery^^, and the one-time note a shop with its own text gets
module: legal_documents, preorder
---

## What do the shipped texts say about the delivery of a pre-order?
- Within thirty days of the order at the latest, except for a product sold as a pre-order, which is delivered, or made available if it is not shipped (#24168), from the day named for it and agreed with the order. Before, the thirty days stood there alone and spoke against the product's line, "Pre-order, ships from …" (#20554).

## What does ^^preorder_delivery^^ hold?
- Empty for an order without a pre-order line; else one sentence that names each such product with its day. The day is the one at the product's line, so a line whose goods are in stock is not named.
- `pg_legal_document_preorder_text()` builds it from the lines: "Pre-order in this order: Hydrangea, delivered from 10/4/2027; Fig, delivered from 1/5/2027." A product that is not shipped reads "E-book, available from 1/5/2027" ([[preorder-not-shipped]]). One product with one day on two addresses is named once. The day is `pg_preorder_active_date()`'s in the site's date order; the words follow the page's language, in all shipped packs.
- The shipped texts write it as `[[ ^^preorder_delivery^^]]` after the paragraph's limit, so an empty field leaves no blank or full stop behind.
- Kept copies (`order_documents`) are written once with the order and never filled again: a day moved later, a renamed product or stock that came in changes none of them.

## What happens to a shop's own text?
- It is never changed. The Legal documents card (Site Settings › Visitors and privacy) names the texts that lack the field in a note until "Got it" is pressed (`pg_legal_document_field_news()`).
- Closed is the `config_text` row `ecommerce_legal_field_seen`. A save of the card writes it too when the note had nothing to say, so a text written later from a built-in one that has the field never brings the note.
- "Got it" is a submit button of the settings form, as on the site copy warning ([[site-copy-warning]]).

## What does the next change to a shipped text need?
- Every language file under `includes/legal_documents/` in the same PR; `tests/legal_preorder_delivery_test.php` counts them and asks each for the limit and its exception.

Related: docs/memory/commerce/order-legal-documents.md, docs/memory/commerce/product-preorder.md
