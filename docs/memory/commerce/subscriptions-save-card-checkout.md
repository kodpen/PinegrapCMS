---
name: subscriptions-save-card-checkout
description: The checkout of an order that charges nothing today but sells a subscription: when the card form stays, save_card, the return, the sentences on checkout, receipt and order screen
module: order_receipt_notes
---

## What does the checkout do with an order that charges nothing today and sells a subscription?
- It saves the card with the payment driver's `save_card()` (`subscriptions-save-card.md`), completes the order and makes its subscription rows; a card that cannot be saved is a failed payment.

Related: docs/memory/commerce/subscriptions-save-card.md, docs/memory/commerce/subscriptions-later-start.md
