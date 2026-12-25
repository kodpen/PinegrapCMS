---
name: product-recall-hunt
description: Bug hunt (2026-12-23) of a product recall: a variant off sale at once, its buyers and recipients found and told, the pieces taken back; what was fixed, read clean and left
module: order_list, order_page_list, audiences
---

## How does a shop find and tell everyone who has the product?
- Orders: Edit Product's Performance card opens All Orders on the product (`order-list-product-filter.md`). "Show the orders of its bundles too" adds the bundles it was sold in; Export keeps the filter and writes the recipients, so a gift's address is in the file.
- Message: a contact group filled by the rule "Bought a product", then an e-mail campaign with the transactional purpose, which goes to those who opted out too (`workflow/decisions-made-product-20.md`). A guest is a contact as well.

## What was fixed?
- A buyer of a bundle that held the product was in neither place: both read `order_items.product_id`, which names the bundle. What a bundle was sold with is in `order_item_components`.
- Contact group rules "Bought a product" and "Bought from a product group" read both. A group on them may gain members (with "no": lose them) at its next refresh.
- The Orders list's product filter offers the bundles, and its Product Name search finds a bundle by a product in it.

## What read clean?
- On a sandbox: a member, a guest who bought twice, a gift to another address, a bundle, a marketplace order; a return recorded by staff for each, received and refunded by hand once; an unpaid order's refusal; no stock put back by a return.
- In the code: a supplier feed never switches on what a person switched off; the reorder reminder and the review request leave out a product off sale.
- Read by earlier hunts, not again: open carts, saved lines, quotes, back-in-stock requests, feeds, marketplaces (`product-off-sale-hunt.md`); refund to card, gift card and points (`order-returns-hunt.md`, `order-paid-three-ways-hunt.md`).

## What was left?
- #19101: a product off sale goes on in its bundles and in running subscriptions, and no screen says so (needs a decision).
- #19102: a counter sale's goods cannot be recorded as a return (needs a decision).
- The Performance card's Returns does not count a piece sold in a bundle, by its own rule (`product-insights.md`); a return names the bundle, not the piece.
- Not tried: a real payment service, a campaign really sent, the invoice's return with Accounting on, a quote made in Accounting.

Tests: `tests/product_recall_test.php`.

Related: docs/memory/commerce/product-off-sale-hunt.md, docs/memory/commerce/order-returns-hunt.md, docs/memory/core/audiences-rules.md
