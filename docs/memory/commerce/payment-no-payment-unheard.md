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
| PayTR | its message; the Site Log line of the attempt's start proves it is ours |
| PayPal Checkout | takes money only when the store captures; an unanswered capture alerts at once, and the earlier payment is asked before a new one (`payment-lost-answers.md`). Its message carries only an order id, so one for another payment stays silent |
| iyzico, Pay With Iyzico | sends no message: the earlier payment is asked about |
| Frozen gateways, PayPal Express Checkout | send no message and answer inside the checkout |

- The line depends on the order (`pg_payment_notify_second_result()`): placed with another payment, placed without one, cancelled, still incomplete and started again for another total, deleted.
- Two pages paid in the same moment: the message that finds the order completed by the other reads it again and is told as second.

## How is another store on the same PayTR account told apart?
- `PG<id>T<time>` names an order number only, which any store may have. `pg_payment_notify_attempt_started()` looks for the number in the Site Log between 5 seconds before and 120 seconds after `<time>` (index `log_timestamp`): the checkout writes "PayTR payment … started for order #…" there.
- Found: ours. Not found while the log goes back further: another store's, silent. Not found and the log begins later (it was cleared): told, as a needless look costs less than a payment nobody hears of.
- An attempt for the order's total still completes an incomplete order as before (`payment-driver-paytr-attempts.md`).

## Alerts once?
- The alert's subject is the order and the payment number, so an earlier alert of the same day about the order does not hold it back, and the same message sent again alerts once a day.

## Tests?
- `tests/payment_second_payment_test.php`. No live PayTR message.

Related: commerce/payment-callback.md, commerce/payment-lost-answers.md, commerce/payment-driver-paytr-attempts.md
