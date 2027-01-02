---
name: order-refunded-amount-writes
description: How orders.refunded_amount is written: every writer adds to the column (pg_order_refunded_add_expr()) under the order's payment refund lock, a return's refund after its return lock
module: payments
---

## Who writes orders.refunded_amount?
- The order screen's and the Site API's refund (`pg_order_refund_send()`, includes/fn/order_refund.php), a return's refund (includes/fn/returns.php) a store credit refund (includes/fn/store_credit_refunds.php), and a cancellation's void beside gift cards (`pg_order_void_beside_cards()`).
- An attempt settled later writes through the same functions; one that came back is the only writer that takes away (`refund-came-back.md`). All add: `refunded_amount = COALESCE(refunded_amount, 0) + <minor units>`. No writer sets an absolute total. Each announces `order.refunded` (`api/order-refunded-event.md`).

## Why does the order screen add instead of writing the total it read?
- It reads the order before the payment service call, a network round-trip. A return or store credit refund recorded during that call added its own amount; writing back `read + refund` dropped it, so the refunded total was too low and a later refund could go past what was paid.
- The value comes from `pg_order_refunded_add_expr($cents)` (includes/fn/payments.php, pure, rounds to whole minor units). After the UPDATE the screen re-reads `refunded_amount`, and the full-refund cancellation compares that fresh total with `orders.total`.

## Is the cap check fresh?
- Yes, on all three writers. Each reads the money left (`total - refunded_amount`) under the order's payment refund lock (`pg_payment_refund_lock_name()`), so none passes its check while another is between its read and its write.
- The order screen takes it without waiting (a second screen refund is turned away). A return's refund takes the return lock (`pg_return_lock_name()`), then the payment lock, waiting `pg_payment_refund_lock_wait()` (30 s), before it reads the return and `pg_return_refund_plan()`; busy is refused with "A refund is being sent for this order". The store credit refund of a cancelled order waits for the payment lock too.
- The figure the screen showed is held too, under the same lock: `refunded_was` (`order-screen-opened-earlier.md`).
- Lock order is always return lock, then payment lock (`pg_return_refund_lock_names()`); nobody takes the payment lock and then a return lock, so two requests never wait on each other. `pg_payment_refund_locks_take()` / `_release()` take in order and let go last first, on every exit. Fixed in #15231 (issue #15063: a return refund and a screen refund both passed the cap and refunded an order twice).
- The cancellation's void takes the payment lock without waiting and goes on unlocked when it is held. No fallback for servers that hold one named lock only: supported servers hold several (`release/database-server-compatibility.md`).

## How is it tested?
- `tests/order_refunded_amount_test.php`: the expression, rounding, and that the screen's handler adds, then reads back before the full-refund check.
- `tests/return_refund_payment_lock_test.php`: the lock order, the cap refusal on the money left, both locks before the read, and no return lock after the payment lock.
