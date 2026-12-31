---
name: payment-stripe-key-refusal
description: Which Stripe error a visitor reads in Stripe's own words (card_error; in the browser validation_error too), which in the site's; a refused key (401, 403, other mode); the log keeps Stripe's words
module: payments
---

## What does a visitor read when Stripe refuses the shop's key?
- "This payment method is not available.", the sentence PayPal Checkout gives for the same case. Before, the visitor read Stripe's own words about the key ("Invalid API Key provided: sk_live_***…").
- `pg_payment_stripe_call_error($call, $setup)` picks it for the calls a visitor waits for: the payment, the Customer of a subscription's first payment, BLIK, and a card saved without a payment (Customer and SetupIntent). Any other refusal goes on to `pg_payment_stripe_visitor_error()`.
- A new call whose refusal a visitor reads uses `pg_payment_stripe_call_error()`, never `pg_payment_stripe_visitor_error()` with the call's message.

## When does a visitor read Stripe's own words?
- Architect (2026-12-30): only when the error's `type` is `card_error`. Another type, or none, reads "The payment was not accepted."; before, the buyer read "No such confirmationtoken: …" or "Your account cannot currently make live charges."
- `pg_payment_stripe_visitor_error($code, $message, $type)` decides, in this order: the site's sentence for a known code (`pg_payment_stripe_known_error()`), Stripe's words for a `card_error`, the general sentence.
- `last_payment_error` and `last_setup_error` carry a `type` of their own, passed the same way.
- Stripe (classic), `submit_order.php`: `pg_payment_stripe_classic_error($exception)` reads the bundled library's exception and follows the same rule, a refused key included.
- Its lost answer (a timeout, an empty reply, a server error, a body that cannot be read) is no refusal: "No answer came from the payment service… Please do not pay again…", a Site Log line and the `payment_notice` alert (`pg_payment_stripe_classic_unclear()`, fn/payments.php). The library sends no idempotency key; before, the buyer read "could not be reached", paid again and was charged twice.
- The activity log shows the code in brackets, or the type when Stripe gave no code: "(invalid_request_error)". `raw.code` stays empty then.

## And when Stripe.js fails in the browser, before a payment is tried?
- Architect (2026-12-30): Stripe.js's words only for `card_error` and `validation_error` (an incomplete card field). Any other type, or none (the browser's own error), reads "Card payments are not available right now. Please choose another payment method."; before, any error's `message` was shown (#23749).
- `assets/js/payment_hosted.js`: the Stripe adapter's `token()` decides by the type and rejects with `visitorText`; the shared submit handler reads that mark alone, never `message`. Another service's adapter decides for itself.
- `visitorText` '' (either type without a text) reads "The card details could not be read. Please check them and try again."

## What counts as the key's fault there?
- `pg_payment_stripe_key_fault()`: what `pg_payment_stripe_keys_raw()` answers (401 and 403 in Stripe's own body, a test key asked about a live object), and also a live key asked about a test object: keys of two modes. A renewal does not count that last one (`subscriptions-provider-keys.md`), so `raw.keys` is unchanged.

## Where does the shop read the cause?
- The activity log line ("Stripe payment for order #… was not accepted: …") and `raw` (message, code) keep Stripe's words.
- A renewal's `error` keeps Stripe's sentence whatever the type: only the staff read it (the subscription's history), and a refused key makes the row wait. "Update card" answers it too, but My Account shows its own sentence (result `shop`).

Tests: `tests/payment_stripe_key_refusal_test.php`, `tests/payment_stripe_test.php`, `tests/payment_hosted_visitor_text_test.php`.

Related: docs/memory/commerce/payment-driver-stripe.md, docs/memory/commerce/subscriptions-provider-keys.md
