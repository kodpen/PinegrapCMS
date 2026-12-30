---
name: payment-stripe-key-refusal
description: Stripe refuses the shop's key (401, 403, other mode) at the checkout: the visitor reads "This payment method is not available.", the log and raw keep Stripe's words; who reads what in each call
module: payments
---

## What does a visitor read when Stripe refuses the shop's key?
- "This payment method is not available.", the sentence PayPal Checkout gives for the same case. Before, the visitor read Stripe's own words about the key ("Invalid API Key provided: sk_live_***…").
- `pg_payment_stripe_call_error($call, $setup)` picks it for the calls a visitor waits for: the payment, the Customer of a subscription's first payment, BLIK, and a card saved without a payment (Customer and SetupIntent). Any other refusal goes on to `pg_payment_stripe_visitor_error()` as before.
- A new call whose refusal a visitor reads uses `pg_payment_stripe_call_error()`, never `pg_payment_stripe_visitor_error()` with the call's message.

## What counts as the key's fault there?
- `pg_payment_stripe_key_fault()`: what `pg_payment_stripe_keys_raw()` answers (401 and 403 in Stripe's own body, a test key asked about a live object), and also a live key asked about a test object: keys of two modes. A renewal does not count that last one (`subscriptions-provider-keys.md`), so `raw.keys` is unchanged.

## Where does the shop read the cause?
- The activity log line ("Stripe payment for order #… was not accepted: …") and `raw` (message, code) keep Stripe's words.
- A renewal's `error` is Stripe's sentence still: only the staff read it (the subscription's history), and a refused key makes the row wait. "Update card" answers it too, but My Account shows its own sentence (result `shop`).

Tests: `tests/payment_stripe_key_refusal_test.php`.

Related: docs/memory/commerce/payment-driver-stripe.md, docs/memory/commerce/subscriptions-provider-keys.md
