---
name: payment-stripe-two-calls
description: A Stripe payment is opened, kept on the order, then confirmed; a lost confirm is read by its id and never repeated, what an earlier payment's state leads to, one open payment per order
module: payments, payment_earlier
---

## In what order does a charge go? (`pg_payment_stripe_pay_with()`)
- Create the PaymentIntent (key `pg-pi-`, BLIK `pg-pi-blik-`), write its id into `orders.transaction_id`, confirm it (key `pg-pi-confirm-`, `pg-pi-blik-confirm-`). Cards, a held payment, wallets, Link, local methods, BLIK and a plan's first charge go this way.
- The caller hands over the writing in `$payment['opened']` and `['dropped']` (`pg_payment_order_keeps()`); the website also writes method, figures and documents then. The row is read back: an order that does not hold the id, or is no longer `incomplete`, is not charged and the payment is cancelled (`pg_api_order_pay()` does the same; its write answers true also when it changed no row).
- Not this way: a renewal is one call repeated under its key (`pg_payment_stripe_charge_call()`), a card saved without a charge is a SetupIntent.
- Why: created and confirmed in one call, a lost answer left no id on the order, and a second try charged again.

## What when an answer is lost?
- The create: nothing was taken. Asked once more under its key, then a plain refusal; the next try opens a payment of its own. One left without an order is never confirmed and no fault.
- The confirm: never sent again. The payment is read by its id: taken → the order is placed; refused → a new try; no answer → `unclear`, the id stays, and every later try asks about it first.
- Another amount, currency or a state not known counts as `unclear`.
- A refused payment is cancelled at Stripe and its id taken off the order.

## What does the payment an order already has lead to? (`pg_payment_stripe_earlier_with()`)
- Succeeded, held or processing for the total now → it completes the order. For another total → voided, then the new charge.
- Still at the bank (`requires_action`) → cancelled, so it cannot be paid later in another tab.
- Opened and never confirmed, or refused → no money was taken. Used again when amount, currency and kind are the same, else cancelled first; a cancel that fails starts nothing new.
- Refunded (`latest_charge.amount_refunded`), cancelled, or not this order's → a new charge.

## May a reader of `transaction_id` take an opened payment for one that waits?
- No. It stays on an order only when the request ended between the two calls. `pg_order_under_payment()` answers `free` and ends it; the checks before a delete ask Stripe and cancel it. A new reader asks one of the two, never the column alone.

## Was it walked?
- On a sandbox with a stand-in for Stripe: refused then paid, no answer three times over, a lost create, two requests at once from two browsers (8 rounds), and a second one while the first took 26 s: one charge or none each time (confirmed 1, 2026-12-31). No real account.

Tests: `tests/payment_stripe_two_calls_test.php`, `tests/payment_unclear_second_try_test.php`. Related: commerce/payment-lost-answers.md, commerce/payment-driver-stripe.md, commerce/stock-holds-placing.md, commerce/order-under-payment.md
