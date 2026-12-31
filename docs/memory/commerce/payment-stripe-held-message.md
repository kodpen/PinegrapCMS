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
- Another order, amount or currency, while the status is `succeeded`, `requires_capture` or `processing`: `unclear` through `pg_payment_stripe_charge_unanswered()`, the answer of a lost reply too: "Please do not pay again before the store has checked it.", a Site Log line that names the payment, and the alert (`payment-unclear-alert.md`). Before, it was told as a refusal and the shopper paid again.
- In any other status nothing was taken: still a refusal.
- What the checkout does after an unclear answer is the same for every cause: the API keeps the stock held, the website's way back lets it go (`stock-holds-placing.md`), and a new try is a new charge.

## Tests?
- `tests/payment_held_message_test.php`: the receiver itself, with the message twice, beside the return and not matching. `tests/payment_stripe_webhook_test.php` (`_hold_*`), `tests/payment_stripe_test.php` (`_taken_intent_that_does_not_match_is_unclear`). Walked against a stand-in for Stripe, not the real service: message alone, twice, with the return, after the return, during a charge without 3-D Secure.

Related: docs/memory/commerce/payment-driver-stripe.md, docs/memory/commerce/payment-lost-answers.md, docs/memory/commerce/payment-return-after-message.md
