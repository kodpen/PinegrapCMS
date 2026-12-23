---
name: subscriptions-save-card-iyzico
description: iyzico saves a card without a payment (order total 0 with a subscription): save_card on /cardstorage/card, the customer's known cardUserKey, refusals, what never leaves the driver
module: subscriptions
---

## How does iyzico save a card for an order that charges nothing today?
- `pg_payment_iyzico_save_card($order, $payment)` (`includes/payments/iyzico.php`), only while "Stored-card renewals allowed by iyzico" is on: it stores the typed card with `POST /cardstorage/card` and answers `saved` with `card_ref` and `card_last4`. The contract: `subscriptions-save-card.md`.

Related: docs/memory/commerce/subscriptions-save-card.md, docs/memory/commerce/subscriptions-iyzico.md
