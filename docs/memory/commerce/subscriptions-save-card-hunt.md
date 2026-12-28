---
name: subscriptions-save-card-hunt
description: Bug hunt of a subscription whose card is saved without a payment (2026-12-28): the checkout that charges nothing, Update card, Stripe and iyzico, the first charge afterwards
module: subscriptions, subscription_card_move, subscription_card_saved
---

## Which area was hunted?
- An order that charges nothing today and sells a subscription, on Stripe and iyzico; "Update card" in My Account; what is kept of the card; the first charge; the mails and the Subscriptions screen.

Related: docs/memory/commerce/subscriptions-save-card.md, docs/memory/commerce/subscriptions-card-moves-service.md
