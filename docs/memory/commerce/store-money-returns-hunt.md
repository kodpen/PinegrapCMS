---
name: store-money-returns-hunt
description: Bug hunt of gift cards, store credit and points through December's refunds, cancels and restores (2027-01-01): what was walked, fixed, read clean and left
module: order_refund_lines, order_refund_rights, store_credit_refunds, store_credit_points
---

## What was walked?
- An order paid with a gift card, store credit and a card charge, and one that gave such money out, through a refund by lines, a refund by amount, a cancel, a restore and a second cancel. Each figure was held against a sum kept apart from the shop's own.

Related: docs/memory/commerce/gift-card-overview.md, docs/memory/commerce/store-credit-refunds.md, docs/memory/commerce/cancelled-order-restored-hunt.md
