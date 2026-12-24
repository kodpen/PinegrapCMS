---
name: payment-no-payment-unheard
description: A second payment of an order (Stripe, PayTR, PayPal, iyzico) is told to the store: which driver says what, how another store on the same account is told apart, one alert a payment
module: payments
---

## What does a second payment of an order do? (#19893)
- The order is never changed or completed twice and its payment id stays. The store gets a Site Log line and one `payment_notice` alert with the order, the amount and the service's own payment number.

| Driver | How the store hears of a payment beside the order's own |
|---|---|
| Stripe | its message; the order's `reference_code` in the metadata proves it is ours |
| PayTR | its message; the shop's mark in the number proves it is ours |
| PayPal Checkout | takes money only when the store captures; an unanswered capture alerts at once, and the earlier payment is asked before a new one (`payment-lost-answers.md`). Its message carries only an order id, so one for another payment stays silent |
| iyzico, Pay With Iyzico | sends no message: the earlier payment is asked about |
| Frozen gateways, PayPal Express Checkout | send no message and answer inside the checkout |

- The line depends on the order (`pg_payment_notify_second_result()`): placed with another payment, placed without one, cancelled, still incomplete and started again for another total, deleted.
- Two pages paid in the same moment: the message that finds the order completed by the other reads it again and is told as second.

## Which message completes an order?
- A payment message completes an order only for a payment this shop started (architect, 2026-12-24, on the owner's rule of 2026-12-15 in `decisions-made-product-234.md`). Otherwise nothing completes, and one alert names the order, the amount and the payment number.
- Stripe, PayPal: the payment id the order keeps, for an order still open and for one placed with its payment pending. A saved card: the order's `reference_code` and the id it keeps. A Stripe renewal: only a subscription that waits for that charge, for its amount.
- PayTR, the last attempt: the id the order keeps. An earlier one: `pg_payment_notify_attempt_started()`.

## How does PayTR's number say who started it?
- It ends in `K` and 16 digits of an HMAC of the order and the time, keyed with the site's `ENCRYPTION_KEY` (`pg_payment_paytr_oid_mark()`). Nothing is stored; 50 characters at most, as `orders.transaction_id`.
- A number without a valid mark (started before the update, no key, the key changed) is looked for in the Site Log, between 5 seconds before and 120 seconds after its time (index `log_timestamp`), where the checkout writes "PayTR payment … started for order #…". The log alone would not do: staff can clear it.
- Neither: not ours, silent unless it would have paid an open order. The log begins later (cleared): told, as a needless look costs less than a payment nobody hears of.

## Alerts once?
- The alert's subject is the order and the payment number, so an earlier alert of the same day about the order does not hold it back, and the same message sent again alerts once a day.

## Tests?
- `tests/payment_second_payment_test.php`. No live PayTR message.

Related: commerce/payment-callback.md, commerce/payment-lost-answers.md, commerce/payment-driver-paytr-attempts.md
