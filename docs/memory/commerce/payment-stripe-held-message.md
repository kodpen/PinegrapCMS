---
name: payment-stripe-held-message
description: Stripe "Authorize": amount_capturable_updated completes the order of a shopper who never came back; an answer that does not match the order is unclear
module: payments
---

## What happens when the shopper of a held payment does not come back?
- With Transaction Type "Authorize" the approved payment is held (`requires_capture`), and Stripe sends `payment_intent.amount_capturable_updated`, never `payment_intent.succeeded`. `notify()` answers it `authorized`; `payment_callback.php` completes the order as for a paid one (`payment-callback.md`), on the website and over the storefront API.
- Before, the event was ignored. The order stayed incomplete, its stock hold ran out after 15 minutes and the money stayed held on the card. No job asks Stripe about such an order; only the shopper opening the cart again, or the order's deletion, found the payment.

## When is the message not used?
- Not `requires_capture`, or something received already (`amount_received` above 0): Stripe sends the same event after a capture of a part of the amount. Also without an order id in the metadata (a renewal's).
- Another amount (`amount_capturable`) or currency: nothing is completed, the staff get the alert. An order already placed: `nothing`. A cancelled one: only the alert.

## What must a shop do?
- Its destination in Stripe needs the event: the connection page lists it with the others (`ui/connections-stripe-page.md`). The last step of 2026.11.0 says so under "To do after this update" to a shop on Stripe whose Transaction Type is "Authorize". A destination without it works as before, and no screen calls it broken: the panel does not know which events a destination has.

## What is an answer that does not match the order? (`pg_payment_stripe_intent_answer()`)
- Another order, amount or currency, in any status, or a status this code does not know: `unclear`, the answer of a lost reply too: "Please do not pay again before the store has checked it.", a Site Log line that names the payment, and the alert (`payment-unclear-alert.md`). Before, it was told as a refusal and the shopper paid again.
- After an unclear answer the website and the API do the same: the units stay held for the 15 minutes (`stock-holds-placing.md`), and the next try asks about this payment before it charges (`payment-stripe-two-calls.md`).

## What if the message comes while the confirm still runs?
- The message waits up to 10 s for the order's lock, then answers 503 `busy` and Stripe sends it again. The shopper gets the receipt, the API 201: one order, one charge, one mail.
- Where the database gives no lock, the message completes the order beside the confirm. A confirm left without an answer then finds it placed by its own payment (`pg_payment_unclear_settled()`): the receipt, or 410 `cart_closed` with the order number, and no alert.

## Tests?
- `tests/payment_held_message_test.php`: the receiver itself, with the message twice, beside the return and not matching. `tests/payment_stripe_webhook_test.php` (`_hold_*`), `payment_stripe_test.php` (`_an_intent_that_does_not_match_is_unclear`).
- `payment_unclear_second_try_test.php` (`_message_that_comes_first_*`). Walked against a stand-in for Stripe, not the real service: message alone, twice, with the return, after the return, during a charge without 3-D Secure.

Related: docs/memory/commerce/payment-driver-stripe.md, docs/memory/commerce/payment-lost-answers.md, docs/memory/commerce/payment-return-after-message.md
