---
name: subscriptions-save-card-stripe
description: Stripe saves a card without a payment (SetupIntent): save_card, the setup form, the return and the setup_intent.succeeded message, and how the callback completes such an order once
module: subscriptions
---

## How does Stripe save a card without a payment?
- `pg_payment_stripe_save_card()` makes a Customer and a SetupIntent (`usage` off_session) for an order that totals 0.

Related: docs/memory/commerce/subscriptions-save-card.md, docs/memory/commerce/subscriptions-stripe.md, docs/memory/commerce/payment-callback.md
