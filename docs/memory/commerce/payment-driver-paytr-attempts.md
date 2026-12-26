---
name: payment-driver-paytr-attempts
description: PayTR payment made in an earlier attempt of the same order (two frames opened): found by the PG<id>T prefix, completes the incomplete order for its total, is told to the store otherwise
---

## What was the symptom?
- Every PayTR attempt gets a new merchant_oid (`PG<order id>T<time>K<mark>`) and the order keeps only the last one as `transaction_id`. A visitor who went back, placed the order again and paid in the first frame was charged, but the callback looked the order up by `transaction_id`, found none and answered `unknown_order` (200 `OK`, no alert): the order stayed incomplete.

## How is it found now?
- `pg_payment_paytr_notify_with()` puts the prefix's order id in `raw['attempt_order_id']`; `pg_payment_notify_attempt_order_id()` reads it (0 for other drivers).
- `pg_payment_notify_order()` looks up by `transaction_id` first; only when no order keeps the oid does it read the order by that id.

## When does it complete?
- `pg_payment_notify_attempt_of_order()`: the attempt's id is the order's, this shop started it and the order is still `incomplete`. `pg_payment_notify_outcome()` accepts it as the order's own payment only when `pg_payment_notify_matches_order()` also holds (amount = total, or the installment difference; currency the order's). Then `complete`, as for the last attempt.
- Not an attempt from before the cart was opened by somebody else: its money goes back (`payment-current-reference.md`).
- The completion records the paid oid as `transaction_id` (`pg_order_payment_completion_transaction()`), so a refund goes to the payment that was taken.
- Owner (2026-12-15): find the order and complete it when the signature and the amount match; otherwise keep the safe answer; never complete an order twice.

## Which attempts belong together?
- Every attempt since the cart was last opened is one run: any of them completes the order while it holds one of them. After a let-go no attempt of the run before does, whoever opened the cart, the buyer too.
- Two clocks that belong together: PayTR's page stays open 30 minutes (`timeout_limit` in `includes/payments/paytr.php`), a cart waits 35 minutes for a payment (`pg_payment_look_seconds()` in `includes/payments/driver.php`). The second must stay the longer: change one, look at the other.

## What when it does not complete the order?
- Another amount or currency, an order already completed, cancelled, placed without a payment or deleted: 200 `OK`, the order is not changed, a Site Log line and one alert name the order, the amount and PayTR's number (#19893, `payment-no-payment-unheard.md`). Before, nobody was told.
- `unknown_order`, silent: an attempt this shop did not start. How that is told: same file.

## How was it verified?
- `tests/payment_paytr_earlier_attempt_test.php`, `tests/payment_second_payment_test.php` (pure outcome cases); no live PayTR call.

Related: commerce/payment-no-payment-unheard.md, commerce/payment-driver-paytr.md, commerce/payment-callback.md, commerce/order-completion-from-payment.md
