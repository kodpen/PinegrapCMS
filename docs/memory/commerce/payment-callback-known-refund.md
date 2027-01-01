---
name: payment-callback-known-refund
description: A refund message for no more than orders.refunded_amount, or the total of an order the cancellation voided, raises no payment_notice alert (owner 2026-12-03, #13057, #13059)
module: payments
---

## Why is a known refund not alerted?
- Owner (2026-12-03): a refund message for no more than the order records as refunded is acknowledged without the `payment_notice` alert; only a refund the store does not know (made on the service's own screen, or for more) alerts. Reason: a refund the store made itself needs no check. Any driver whose `notify()` answers `refunded`.
- Same unit: the answer's `amount` and `refunded_amount` are hundredths of the order's currency; Stripe's `amount_refunded` is cumulative, so each part refund's message is ≤ the recorded total.
- Race: the order screen holds `pg_payment_refund_lock_name()` from before its service call until `refunded_amount` is written; the receiver waits for it (`GET_LOCK`, 10 s), then reads the order again. A return's driver refund takes it too.
- A refund message while an attempt of the order is open makes the store ask the service about that attempt; the alert names it when it stays open.
- The cancellation's own void (`cancel()` refunding a taken payment) writes `refund_status = 'refunded'` and `refund_reference`, not `refunded_amount`. `pg_payment_notify_order_voided()`: a `cancelled` order with `refund_status = 'refunded'` and a reference not starting `store_credit:` knows its whole `total` as refunded (#13059). Before, the void's own message raised the alert.
- Left as they were: `refunded_amount` is not written by the void (but where cards paid a part: `order-cancel-void-beside-cards.md`), so the dashboard's 'To refund' lane and other readers see the same figures. An operator's "marked as processed" refund also counts as known; a store credit refund of a cancelled order does not (the card was not refunded).
- The void holds `pg_payment_refund_lock_name()` (taken with no wait) from before the driver's `cancel` until `refund_status` is written, so a message arriving in between waits for it.

## How is it tested?
- `tests/payment_callback_refund_test.php`: equal, below, above, refunded_amount 0 or missing, no amount, another driver, dispute untouched; the cancellation's void known up to the total, and not for more, an order not cancelled, another refund status, no reference or a store credit one.

Related: commerce/payment-callback.md, commerce/order-refunded-amount-writes.md, commerce/payment-driver-stripe.md
