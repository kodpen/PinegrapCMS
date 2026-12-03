---
name: payment-callback-known-refund
description: A refund message (Stripe charge.refunded) for no more than orders.refunded_amount is acknowledged as nothing without the payment_notice alert (owner 2026-12-03, #13057); the unit, the refund lock wait
module: payments
---

## Why is a known refund not alerted?
- Owner (2026-12-03): a refund message for no more than the order records as refunded is acknowledged without the `payment_notice` alert; only a refund the store does not know (made on the service's own screen, or for more) alerts. Reason: a refund the store made itself needs no check. Any driver whose `notify()` answers `refunded`.
- Same unit: the answer's `amount` and `refunded_amount` are hundredths of the order's currency; Stripe's `amount_refunded` is cumulative, so each part refund's message is ≤ the recorded total.
- Race: the order screen holds `pg_payment_refund_lock_name()` from before its service call until `refunded_amount` is written; the receiver waits for it (`GET_LOCK`, 10 s), then reads the order again. A return's driver refund takes no such lock (narrow window: alerts).
- Not known: the cancellation's own void (`cancel()` refunding a taken payment) writes `refund_status`, not `refunded_amount`, so its message still alerts (#13059).

## How is it tested?
- `tests/payment_callback_refund_test.php`: equal, below, above, refunded_amount 0 or missing, no amount, another driver, dispute untouched.

Related: commerce/payment-callback.md, commerce/order-refunded-amount-writes.md, commerce/payment-driver-stripe.md
