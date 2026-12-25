---
name: order-refunded-with-card-part
description: When an order reads "Refunded", "Partially refunded" or "Paid": the payment and the gift card or store credit part count together; one rule, its SQL twin, and what an order paid by cards alone says
---

## When does an order read "Refunded"?
- Architect (message 5321, point 5): when what was paid came back whole, the payment and the part gift cards or store credit paid. `orders.total` and `orders.refunded_amount` hold payment money alone, so `refunded_amount >= total` does not say it.
- "Partially refunded": some of either came back. An order cards paid whole (`total` 0) reads "Paid", and "Refunded" once the cards' part is back.
- What the cards gave and what is still owed of it: `gift-card-part-owed.md`. A card that failed at checkout gave nothing and holds nothing back.

Related: docs/memory/commerce/gift-card-part-owed.md, docs/memory/commerce/order-gift-card-owed.md, docs/memory/commerce/orders-list-columns.md
