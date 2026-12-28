---
name: product-withdrawal-mark
description: products.withdrawal_exempt, a product with no right of withdrawal and its reason: the mark of today holds for placed orders too, where it is set, the two reasons that need the buyer's consent
module: withdrawals
---

## What does the mark hold?
- `products.withdrawal_exempt`, '' for a product that has the right (every product there was), else a reason's code. Codes and words: `pg_withdrawal_exempt_reasons()`, the list of Directive 2011/83/EU, art. 16.
- The Workspace's change types write the codes out (`workspace/changes.php`), so that no Workspace page loads the module; a test holds the two together.

## Which mark counts for an order already placed?
- Owner (2026-12-25): the product's mark of today. The order line keeps no copy; a column for it was refused.
- A line whose product is deleted has the right: no mark can be read, and a doubt is settled for the buyer.
- `pg_withdrawal_line_exempt()` alone answers. The function that takes statements asks it, and so does the last day of the order view, the panel and the storefront API: `pg_legal_withdrawal_of_order()` gives no date where none of the goods sent has the right today (`pg_withdrawal_sent_goods_have_right()`).
- The document copies the buyer accepted at checkout are never rewritten.

## Is a donation or a payment on an account withdrawn from?
- No. Architect (2026-12-28): a gift is no purchase, and a payment on an account settles an earlier debt. Both are the product kind `selection_type = 'donation'`, the one whose amount the buyer types; nothing tells the two apart, so one reason words both. A shop can still give either back by hand.
- `pg_withdrawal_line_exempt()` answers `no_purchase` for it, unless the shop marked the product: then the mark. It is no code of the list and no product can be marked with it; `pg_withdrawal_line_reason()` words both kinds.
- An order of such lines alone offers no withdrawal and has no last day. Nothing is stored, and nothing is asked at the checkout.

## Where is it set?
- Edit Product › After the sale › Right of withdrawal. Where the product stands in a placed order, a changed mark shows "This also holds for the orders already placed with this product."; the change is in the audit trail like any other field.
- The reasons "digital content" and "service carried out in full" show what the shop must have obtained (`pg_withdrawal_exempt_conditions()`): the buyer's express consent before the supply began and their word that they lose the right by it, art. 16 (a) and (m). The software asks for no such consent.
- A copy and a change of a variant set keep it; the API, MCP and a proposal have the field `withdrawal_exempt` (null or empty: has the right).
- The products file has the column too: an empty cell leaves the product as it is, `0` or `none` takes the reason off, a word that is no code leaves the row out and names it.

Related: docs/memory/commerce/order-withdrawals.md, docs/memory/commerce/order-withdrawal-deadline.md
