---
name: order-returns-credit-ceiling
description: A return's refund as store credit gives at most what is left on the order once the ERP card paid some back by hand, on View Return and an assistant's card; no warning about a record
module: returns, return_refund_less
---

## How much store credit can a return's first refund give?
- At most what is left on the order by `pg_order_refund_left()`, the measure of every other refund, plus the gift card part still owed. Of 93.30 with 21.65 paid back by hand, 71.65; with all of it paid back, nothing. Architect (2027-01-01, channel message 14604).
- With or without a payment service, with the ERP off too. The payment by hand cancelled in the ERP, the ceiling rises again.
- A refund recorded as made another way asks nothing: a payment by hand may be its counterpart. A goodwill credit from the customer's own screen is no refund and asks nothing.
- The rest of a return ([[order-returns-refund-the-rest]]) had the ceiling before.

## Which symptom did it fix? (#24261)
- With everything of an order paid back by hand, the whole return could still be given as store credit: the customer got more than was paid. 2026.4.10 has no return requests: not affected.

## Where is it asked?
- `pg_return_refund_plan()` carries `credit_left` (payment money) and `credit_by_hand`, of every order; `service_left` and `paid_by_hand` stay the payment service's. `pg_return_refund_plan_for($plan, 'credit')` puts `credit_left` in the place of `remaining` for the split, the bonus and "was it the last of the money".
- `pg_return_credit_refusal()`, inside `pg_return_rest_refusal()`, is the one sentence of View Return and an assistant's card: the sum paid back, the most store credit can give, and to cancel a payment recorded by mistake.
- The API gives no store credit for a return (`driver` and `manual` alone); after one was given, its `refund_suggested` and `paid_back_by_hand` count it.

## What does View Return say?
- Where store credit gives less than the goods come to, the warning on the Payment Refund card says the most it can give. Nothing left: "Give it as store credit" is not offered, and the line that asks to give the money back another way is not said.
- "Left to refund on this order" has the payment by hand taken off where the order has a customer account or a payment service.
- No "this payment may be the record of this refund", unlike the payment service: a payment by hand is never the record of a credit.

## Does a refund after a credit see it?
- Yes, nothing had to change: the credit is in `orders.refunded_amount`, and `pg_credit_refund_sent_part()` leaves it out of what a payment by hand may record. 43.30 as credit and 21.65 by hand, whichever came first: the service, another credit and View Order give 28.35 at most.
- The ERP card's "Refund of the money" counts a credit as settled (confirmed 1, 2027-01-01).

Tests: `tests/return_refund_less_test.php`, `tests/returns_without_goods_test.php`, `tests/workspace_change_return_money_test.php`, `tests/order_refund_paid_back_test.php`. Tried on a sandbox over a stand-in of Stripe, two presses at once too (confirmed 1, 2027-01-01).

Related: docs/memory/commerce/order-returns-first-refund-ceiling.md, docs/memory/commerce/store-credit-refunds.md, docs/memory/commerce/order-refund-after-erp-paid-back.md
