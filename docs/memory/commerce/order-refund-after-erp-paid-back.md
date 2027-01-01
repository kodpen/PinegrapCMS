---
name: order-refund-after-erp-paid-back
description: A refund after the ERP card paid money back ("Refund of the money"): the ceiling every refund door asks, and when a payment by hand is the record of a refund or other money (#24144)
module: order_cancel_paid_back
---

## How much can Refund on View Order give once the ERP card paid some back?
- What was paid less what was given back from the ERP card, the measure of a cancel: `pg_order_refund_open()` over `pg_order_refund_left()`. Of $119.85 with $39.95 paid back, $79.90. Architect (2027-01-01, channel messages 14357 and 14364).
- All of it paid back: the window has no amount and no button, only why; goods still come back with Record a Return. A counter sale keeps its lines, which come off with 0.
- Asked by the window, `pg_order_refund_plan()` (the save, the Site API, its dry run), an assistant's card, a counter sale (`pg_order_refund_till_money()`), "Send It Again", a return's first refund through the service or as store credit and its rest. A higher sum is refused with the sum paid back and the sum left.
- Everybody with the orders right reads the sum; the till, the account and the document are not named.

## Which symptom did it fix?
- $39.95 paid back from the card, then refunds of $39.95 and $79.90 through the service: $159.80 of $119.85. All of it paid back: $119.85 went out once more. The published 2026.4.10 offers the same.

## How is a payment told from the record of a refund?
- A payment a person records for an order names no refund. The order in time decides (`erp_paid_back_walk()` in `includes/erp/paid_back_apart.php`), no column does.
- Recorded before a refund that asks the ceiling: money of its own, for good. That refund gave only what was left beside it.
- Recorded after a refund no payment shows yet: that refund's record, and no second payment is written.
- A refund through a service counts from the moment it was asked for (`order_refund_attempts.created_at`), so one answered late is recorded by the payment written in between.
- A return's first refund through the service asks the ceiling too ([[order-returns-first-refund-ceiling]]), and so does store credit ([[order-returns-credit-ceiling]]). One only recorded asks none: a payment before it may be its counterpart written first, and is read so.

## What does the till show?
- With an automatic receipt the refund gets its own payment out (`erp-auto-receipt-taken-back.md`). Goods and money back, the account is at zero.
- With payments recorded by hand, or the ERP off, nothing is written by itself; the ceiling still holds, before and after staff record the refund.

## Does it cancel the order?
- All of what is left given back: yes, the money is all back (`order-refund-cancels.md`). By lines only once no goods are left.

## What is left?
- An older order whose staff wrote the payment before the refund it records reads as paid back twice: less is offered, never more. The rest goes out from the ERP card.
- A person who records a refund the till paid by itself already: the books hold it twice, and it comes off what is left.

Tests: `tests/order_refund_paid_back_test.php`, `tests/erp_auto_receipt_back_test.php`. Tried on a sandbox over stand-ins of iyzico and Stripe (confirmed 1, 2027-01-01).

Related: docs/memory/commerce/order-cancel-erp-paid-back.md, docs/memory/commerce/order-view-erp-paid-back.md, docs/memory/commerce/order-returns-refund-the-rest.md
