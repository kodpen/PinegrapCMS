---
name: subscriptions-save-card-stripe
description: Stripe saves a card without a payment (SetupIntent): save_card, the setup form, the return and the setup_intent.succeeded message, and how the callback completes such an order once
module: subscriptions
---

## How does Stripe save a card without a payment?
- `pg_payment_stripe_save_card($order, $payment)`: a Customer as for a first payment, then `POST /v1/setup_intents` confirmed with the ConfirmationToken: `usage` off_session, card (and Link) only, `use_stripe_sdk` false, metadata `order_id`, `reference_code`, `currency`. A lost answer is asked for once more under the same key; it is never unclear, as no money moves.
- Answers `saved` (`card_ref` `cus_…|pm_…`, last four digits) with an empty `transaction_id` (the id is in `raw.setup_intent`), or `redirect` with `transaction_id` `seti_…` and state `setup_intent`, `order_id`.
- An earlier payment the order still keeps (`pi_…`) is given back or cancelled first (`pg_payment_stripe_earlier_with()`).

## What does the form need?
- `prepare()` with amount 0: `client.mode` `setup`, currency and method types; no amount, capture method or `setup_future_usage`. `payment_hosted.js` builds the Payment Element from it. `_eo_hosted_card_html(0)` draws it for an order whose card is saved (`subscriptions-save-card-checkout.md`).

## What must the checkout do with it?
- On `redirect` write what a payment's redirect writes (`pg_payment_started_order_values()`, `pg_order_payment_started_query()`), else the message cannot complete the order.
- On the return `complete()` reads the state: the SetupIntent must be this order's. One not finished at the bank is cancelled, so it cannot succeed behind the next try.
- When `pg_order_complete()` answers null the message was first: still call `pg_subscription_checkout_record()`.

## When does the message complete the order?
- `setup_intent.succeeded` → `saved`. A SetupIntent without `order_id` (the card update page's) or without a kept card is ignored.
- `pg_payment_notify_saved_matches()` (`callback.php`): the same reference code, the `seti_…` id the order keeps, the order's currency, and `pg_payment_notify_order_free()`: kept total 0, its discount's offer still in the cart, no shipping added since. The completion refuses again if the total is above 0 or the items changed.
- The card's digits are read from Stripe for the order and the row (`card-kept-by-order.md`).
- Then `pg_order_complete_from_payment()` and the subscription rows, as for a payment. Only one of the return and the message completes it (`pg_order_complete()`); the other changes nothing.
- The completed order has no transaction number and `paid_at` 0, as every order that totals 0 (`saved` in `$paid`).
- Not for this order as it is now: log line and alert "Nothing was charged and the order was not completed". Another try's id or another shop's order: nothing.

## What must a running shop do?
- Tick `setup_intent.succeeded` on its Stripe webhook (the settings' webhook help lists it). Without it only the visitor's return completes the order.

## Tested?
- `tests/payment_stripe_save_card_test.php` with a stand-in for Stripe; the checkout and the message on a sandbox with one too. No Stripe test-mode run: the requests follow Stripe's documentation.

Related: docs/memory/commerce/subscriptions-save-card.md, docs/memory/commerce/subscriptions-stripe.md, docs/memory/commerce/payment-callback.md
