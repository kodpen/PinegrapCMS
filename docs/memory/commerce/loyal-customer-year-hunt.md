---
name: loyal-customer-year-hunt
description: Bug hunt (2026-12-23) of one good customer over a year: points, store credit, referral, returns, a counter sale; fixed the credit choice on a cancelled counter sale (#19275)
module: store_credit_points, referral
---

## Do a loyal customer's points, credit and referral rewards stay right over a year of orders, returns and cancels?
- Yes for site orders. Walked on a sandbox: points of two orders turned into credit; an order paid by a points card, a referral card, a card given by hand, a gift card and a payment together; half returned as credit, the rest cancelled, restored and cancelled again; a EUR order; credit that ends, with its mail; two counter sales. Read in code only: group prices, an offer used twice, a guest order of the same address, a correction by hand.
- There are no points for a sign-up, a review or a birthday, points never run out (only a credit card has an end date), and points buy no gift: they come from completed orders and become store credit.

## Who is offered "Give it as store credit" on a cancelled counter sale?
- The buyer: `view_order.php` asks `pg_credit_refund_possible()` with `pg_order_rights_user_id()`, for the "Mark refund as processed" window and for the cancel window's line. A walk-in sale is not offered it.
- Before #19275 both asked with `orders.user_id`, which on a counter sale is the operator who rang it up: a walk-in sale offered credit "to the customer's account" that was the operator's own.

## What was checked and is right?
- Points taken by a return and by the cancel after it add up to what the order gave; the balance never went below zero.
- Seven one-unit returns add up to the order's money exactly, the refund bonus only on the payment part; the later cancel owes 0.
- An order paid wholly by credit (total 0), given back once, refuses Restore and a second refund.
- The friend's order returned after the reward was spent takes nothing from the inviter.
- The expiry notice goes once, 14 days before; the balance leaves the ended card out before the job closes it.
- The member's order page, the order screen and the customer report gave the same total, refund and net.

## What looks like a fault here and is not?
- My Account with a stored custom layout shows neither the Store credit section nor cancelled orders: the layout decides.
- An order whose payment part went back in full reads "Refunded" and is left out of the customer report, although credit or a gift card paid the larger part and those goods were kept: `orders.total` is the payment part, and the count follows it (docs/memory/commerce/customer-value-summary.md).

Tests: `tests/local_order_test.php`.

Related: docs/memory/commerce/reward-points-store-credit-hunt.md, docs/memory/commerce/referral-programme-hunt.md, docs/memory/commerce/order-paid-three-ways-hunt.md, docs/memory/commerce/guest-becomes-member-hunt.md
