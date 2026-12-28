---
name: payment-provider-changed-hunt
description: Bug hunt of a shop that changes its card provider (2026-12-24, #19394): refunds and voids of the old provider's payments, Disconnect and running subscriptions, what read clean, what was left
module: payments, connections_screen, subscriptions
---

## Which provider does a refund ask after the change?
- The one that took the payment (`payment-provider-of-order.md`). Only an older order that does not say is asked at the gateway of now, which may not know the payment.
- A payment id that is not the driver's is refused before anything is sent: `pg_payment_not_own_failure()` (`includes/payments/driver.php`). Stripe's ids start with `pi_` or `ch_`, iyzico's are digits only (`pg_payment_iyzico_foreign_payment()`).
- The sentence: "Payment … was not taken by Stripe: another payment provider took the cards then. … Refund it on that provider's own screen …". The cancellation's log line names it too, and the order goes to refund pending.
- Before, Stripe's driver sent the operator to Stripe's own screen, where the payment does not exist, and iyzico's was asked about a `pi_` id and said to try again later.

## What does Disconnect say?
- On the provider's page of Connections the question also names the running subscriptions charged through it (`pg_subscription_driver_running()`: active, past due, paused) and that its payments can no longer be refunded from here (`pg_connections_disconnect_leftovers()`). Before: only "The … keys are removed from this site."
- "Where it is used" has a row "Subscriptions" with that count, also while another gateway takes the cards: its keys are still needed. Only for who may manage the keys.

## What read clean?
- A late signed Stripe message after the change completes the order: the callback goes by the driver in its address, not by the chosen gateway.
- A form's fee and a booking's deposit keep the driver they started with and finish the return with it.
- Renewals follow `subscriptions.driver`, so they go on at the old provider while its keys are stored, until the customer enters a new card.
- PayPal Checkout, PayTR and Pay with iyzico are methods of their own: their orders refund through their own driver, switched on or off.
- A checkout page drawn before the change and sent after it asks for the card again; nothing is charged.
- A gateway is newly chosen only once its keys are stored.

## What was left?
- Done since: renewals without keys (#19409, `subscriptions-provider-keys.md`), subscriptions that move (#19410, `subscriptions-card-moves-service.md`). Another account of the same service: #23009, `subscriptions-card-of-earlier-account.md`.
- iyzico's test or live host follows the shared Mode of the Payment Methods card, so iyzico renewals and refunds go to its sandbox while another gateway is tried in Test. Read in the code only.

Tests: `tests/payment_provider_changed_test.php`.

Related: docs/memory/commerce/payment-provider-of-order.md, docs/memory/commerce/payment-refunds.md, docs/memory/commerce/payment-drivers.md, docs/memory/commerce/subscriptions-renewal.md, docs/memory/ui/connections-payment-services-page.md
