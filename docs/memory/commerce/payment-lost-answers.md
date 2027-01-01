---
name: payment-lost-answers
description: A payment service's answer lost or given twice: the earlier payment asked about first, a charge repeated under its key, "do not pay again", the second payment alert
module: payments
---

## What happens when the shopper pays again after a lost answer?
- An order still `incomplete` keeps the payment it was sent away with (`transaction_id`). `authorize()` asks the service about it first.
- What happens when the money cannot be given back, and the other doors: `payment-asked-before-close.md`.
- Stripe (`pg_payment_stripe_earlier_with()`): what each state of the payment leads to is in `payment-stripe-two-calls.md`.
- PayPal (`pg_payment_paypal_earlier_with()`): a COMPLETED order whose capture is COMPLETED or PENDING pays the order; for another total it is refunded in full. An order never captured took nothing: a new one.
- iyzico: `payment-iyzico-earlier-payment.md`. Another provider or method chosen for the second try: the first one's service is asked (`pg_payment_earlier()`).
- The service does not say (no answer, 5xx): nothing new is charged, "The payment service could not be reached.", the wait is kept.
- Before: the checkout said "Please try again." and the second try charged a second time.

## What happens when the charge itself is not answered?
- Stripe: the payment's id is on the order before it is charged; a lost answer is read by that id and nothing is sent again (`payment-stripe-two-calls.md`).
- Still unknown: `unclear`, the sentence "No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it." and a Site Log line that names the order and what to look for.
- iyzico has no such key: the payment is read back instead (`payment-iyzico-lost-answers.md`).
- A request that never left the server (`request_size` 0) stays a plain refusal.

## What when the return itself is not answered?
- Stripe and PayPal at `complete()`: the same sentence, the alert, and the wait kept (`payment-provider-of-order.md`). Before: "The payment could not be verified. Please try again."

## What do staff see of a second payment?
- `pg_payment_notify_second_payment()`: a taken payment whose order keeps another one → a log line and the `payment_notice` alert. The order is not changed. What each driver does and how another shop's order is told apart: `payment-no-payment-unheard.md`.
- `pg_payment_notify_wait_placed()`: a message for an incomplete order with no payment id waits up to 10 s for the checkout that is still writing it. Before, a card charged without the bank's page could raise a false "not completed" alert.

## What read clean?
- The same callback twice (`mark_paid` only where `paid_at` is 0; `pg_order_complete()` completes once), the message before the return, PayTR's callback, PayPal's capture and refund request ids, a reloaded 3-D Secure return (the row's claim).

## What was left?
- An unknown charge also raises an operations alert (`payment-unclear-alert.md`).
- No real service was called.

- Cannot be asked, so the order keeps a mark until the store has checked (`payment-unanswered-mark.md`): Authorize.Net, First Data, ClearCommerce, Payflow Pro, Payments Pro, Sage, classic Stripe, PayPal Express Checkout. Not asked about first: an add-on driver without `earlier()`.

## Tests?
- `tests/payment_unanswered_test.php`, `payment_unclear_second_try_test.php`.

Related: commerce/payment-unclear-answers.md, commerce/payment-callback.md, commerce/payment-stripe-two-calls.md, commerce/payment-driver-paypal.md
