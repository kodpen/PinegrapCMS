---
name: payment-current-reference
description: Money is taken only by a return or a notice whose reference is the order's own current one; how an order lets go of a payment that ran out, what a return and a late message then do
module: payment_current, order_under_payment
---

## Which payment may pay an order?
- Only the one whose reference the order holds now (`orders.transaction_id`), whichever driver it is. The reference is compared, never the cart's contents or its customer. Architect (2026-12-25), `workflow/decisions-made-product-360.md`.
- `pg_payment_call()` checks it before a driver's `complete()`, so a checkout, a form's fee and a deposit all keep it; a new caller reads the order under `pg_payment_order_lock()`.
- The old PayPal Express Checkout, which is no driver, keeps it too: `paypal-express-current-token.md`.

## Where does an order let go of a payment?
- One place, `pg_payment_let_go()` (`includes/fn/payment_current.php`), called by `pg_order_under_payment(…, $opening = true)` under the payment lock, when somebody takes the cart over and nothing can come of its payment.
- The reference is cleared and kept as a row of `iyzipay_3ds_state` (`conversation_id` = reference, `payment_id` = `let go`, later `let go, settled`). No column of its own; Clean Up removes the row after 30 days.
- A visit that started a payment before that is no longer the one paying: `pg_order_payment_is_mine()`.

## What does a return with another reference do?
- `pg_payment_return_hold()` runs before the checkout writes anything. The cart leaves the visit and the cart page says that it was taken over or closed and that nothing was taken. The same when the cart is gone or was paid by another payment.
- PayPal and iyzico's 3-D Secure take money only when the store asks, which it does not. Stripe and iyzico's own page are asked through `earlier()`, and what they took goes back.
- An empty reference that was never let go of still counts: a payment started before the update.

## What does a late message do?
- `pg_payment_let_go_notified()`: the order is never paid by it. The money goes back once, by the driver's `cancel()` or else `refund()` (PayTR); one line and one alert name the payment and the amount. A failure says MANUAL REFUND REQUIRED.
- PayTR numbers each attempt: with the one it held the order lets go of every attempt before it (`pg_payment_let_go_find()`). The same buyer's earlier attempt still completes the order while nobody opened the cart (`payment-driver-paytr-attempts.md`).
- The callback decides and completes under the order's payment lock; a busy order is answered 503 and the service sends the message again.

## Tests?
- `tests/payment_current_test.php`, every driver, with two requests at once.

Related: commerce/order-under-payment.md, commerce/payment-lost-answers.md, commerce/payment-no-payment-unheard.md
