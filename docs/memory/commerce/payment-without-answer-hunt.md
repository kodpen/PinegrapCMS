---
name: payment-without-answer-hunt
description: Bug hunt of a payment the service did not answer (2026-12-31): a second press, a deposit whose time is gone, the next day, an Express return; what was fixed, read clean, left
module: payment_unanswered, payment_earlier, booking_deposit_pay, order_under_payment
---

## What was fixed? (PR #23970)
- A booking's deposit was charged without the order's payment lock, unlike the checkout and a form's fee: Stripe's message could complete the order during the charge, and a lost answer then alerted for a paid order. `pg_booking_pay_charge()` takes the lock and reads the order after it.
- A deposit whose payment had no answer, Pay pressed after the time was gone: "Please pick another one", the payment not asked about and forgotten by the visit. Now it is asked about first; the visitor picks another time only when nothing was taken.
- A signed-in customer on another device read "Finish the payment where you started it" of a charge nobody can ask about (`payment-unanswered-mark.md`), beside an empty new cart. Now "Please do not pay again before the store has checked it."
- PayPal Express opened again after an unanswered charge and a changed cart: "Nothing was charged. Please review your order and try again.", and the held units went. `pg_payment_return_hold()` now stops every Express return of a marked order with the true sentence and the alert.
- A guest, or whoever opens the cart's link, read of such a cart that it "is being paid for right now", for days: now that the store is checking a payment made for it (#23973).

## What was tried on a sandbox?
- An order with the mark, a day old: `/cart`, `/express-order`, My Account and its Retrieve link, the cart's own link as customer and as guest, View Order, its print, All Orders. The mark is printed nowhere; the customer's sentence at 1,440 and 390 px, light and dark (the sample site has no dark design).
- The deposit with a Stripe payment nobody can ask (no keys), its hold ended: before and after the fix.

## What read clean?
- Stripe: earlier payment, look, second try with another total, a saved card after an unclear payment, the message before, during and after the confirm. PayPal: a repeated capture, an order captured by another return.
- The mark: written and taken off under the order's lock, met by every method, an order that comes to nothing included; the staff's lift; delete, export, API, invoice, abandoned cart mail.
- The storefront API refuses a cart under an open payment (409 `cart_being_paid`) before any figure is written.
- A form's fee: lock, record deleted meanwhile, asked about before another way.

## What was left?
- A visitor who goes Back from an unanswered deposit and takes another time pays a second deposit: the staff have the alert of the first one, no door asks about it again.
- The abandoned cart mail goes to a cart whose Stripe, PayPal or iyzico payment had no answer; opening it asks the service first (`payment-iyzico-earlier-payment.md`).
- There is no payment of an invoice in My Account (`../erp/erp-not-built-on-purpose.md`). Not walked: subscription renewals (`subscriptions-renewal-not-sent.md`), a base currency move while an order is marked, any real service.

Tests: `tests/booking_deposit_unanswered_test.php`, `order_under_payment_test.php`, `paypal_express_current_token_test.php`.
Related: docs/memory/commerce/payment-lost-answers.md, docs/memory/commerce/payment-asked-before-close.md
