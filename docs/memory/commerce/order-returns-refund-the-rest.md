---
name: order-returns-refund-the-rest
description: Giving the rest of a return whose refund gave back less than was paid for the goods: the second refund on View Return, its ceiling, what it books again and what it does not (#24134)
module: returns
---

## Can a return that was refunded for less be refunded again? (#24134)
- Yes: on View Return's Payment Refund card, with `action=refund` of `POST /returns/{id}` and from an assistant's card, with the right of the first refund. Closed since, it can too and stays closed.
- Architect (2027-01-01, channel message 14287): the payment service gave less, or staff typed less: both may give more, up to the rest. Before, with the ERP on, the rest had no door at all.
- `pg_return_rest_open()` opens it, `pg_return_rest_refusal()` (`return_refund_less.php`) is the one check of the amount, and `pg_return_refund()` walks the road of a return whose exchange order was cancelled (`freed`), marked `second`.

## How much can it give?
- What the goods come to less what paid an exchange order and what its refunds gave, at most what is left on the order (`pg_order_refund_left()`, which a cancel reads too). Shipping is no part of it.
- A rest of one or two of the smallest units a line is rounding and opens nothing: the same pieces come to another cent once others of their line went back.
- Split as at the first refund. Less given again leaves a rest again.

## When is it closed?
- Architect (2027-01-01, message 14364): while the order's ERP card holds money paid back by hand beyond what the refunds count and the order's payments are recorded by hand or the ERP is off (`pg_return_rest_by_hand()`). Every door says so; the payment cancelled, it opens.
- With an automatic receipt it is open beside such a payment, up to what is left (#24144, [[order-refund-after-erp-paid-back]]): of 93.30, 21.65 given and 60.00 by hand leave 11.65.
- While a refund of the order waits for a clear answer, and while the return's refund came back and waits for "Send It Again".
- The order cancelled; the return recorded with 0, whose money went back from the order screen.

## What does the screen say?
- Warning and a filled amount box only where the service gave less: `pg_return_fell_short()` reads the sum asked for, which a settled attempt keeps alone in `details` (`{"asked":4330}`), and takes off what went back since, by an amount on the order's screen too.
- Staff typed less: a plain sentence, an empty box.
- One refunded before #24134 keeps no asked sum: the plain sentence.

## What is booked the second time?
- The money alone: `orders.refunded_amount`, a second `order_refunds` row with the same note, `refund_amount` of the return as the sum of both; method and reference are the last refund's. `refunded_at` stays the day of the first.
- The audit line, `order.return.refunded` and the e-mail carry the sum given now.
- Not again: points, folder access, tickets, stock, the units that never left, the return invoice. The screen goes on to Return an Invoice only while no return invoice may be the return's.

## Where is it in the ERP?
- A payment out tied to the order (`erp_cash_transactions.order_id`), beside the first one and out of the same till: written by itself where the order has an automatic receipt (`pg_order_auto_receipt_back()`), else recorded on the order's "Refund of the money" step. The return invoice is not touched.

## Who reads two rows of one return?
- The tax report and the accounting sync group them by the return. Order profit added the units twice (64.95 off for 43.30); `erp_order_profit_refund_notes()` now joins them.

## What is left?
- With the ERP off the rest can also go out on View Order as an amount, which names no return: the card still offers it, with an empty box, at most what is left on the order.
- Its exchange order cancelled after a refund for less: first the part that order had goes back, then, with another refund, the rest.

Tests: `tests/returns_without_goods_test.php`, `tests/return_refund_less_test.php`, `tests/erp_order_profit_returns_test.php`. Related: docs/memory/commerce/order-returns-refund-given-less.md, docs/memory/commerce/order-refund-attempts.md
