---
name: return-refund-part-paid
description: What a return of a partly paid order gives back: what was received less what is still owed for the goods kept, on the card, in the save and in the API (#20688)
module: returns
---

## How much does a return of a partly paid order give back? (#20688)
- At most what was received less what is still owed for the goods kept, never below 0. The same figure before and after Payment Received.
- Example: 1,545.00 (900.00 + 600.00 + 45.00 shipping), 463.50 received. The 900.00 goods back: 645.00 is kept, so 0.00. Both back: 45.00 shipping is kept, so 418.50.
- Before, nothing could be given back until Payment Received was pressed, and after it the whole value of the goods, more than had come in.

## What counts as received, and as owed?
- Received: the receipts on the order's invoice, what gift cards gave and store credit, less what earlier refunds of the order gave back.
- Owed for the goods kept: the order's total less the lines of this return and of the refunded returns before it, with their tax. Shipping comes off only when a return invoice gives it back.

## Which orders does it hold for?
- An Offline Payment order with a receipt on its invoice that does not cover the total, and a counter sale paid in part or not at all.
- Not an order paid in full, an order on the customer's account (`order-return-on-account.md`), or any order while the ERP is off: no receipt is known there.

## Who asks for the figure?
- One function gives it to `pg_return_refund_plan()`; the Payment Refund card, the save under its lock and the API's check all read the plan. The save works it out again and takes nothing from the form.
- The card names both amounts and links to Record a Receipt when the rest did arrive.
- A refund of 0.00 is still recorded: its return invoice takes the goods off what is owed.

Tests: `tests/return_refund_part_paid_test.php`.

Related: docs/memory/commerce/counter-sale-returns.md, docs/memory/commerce/gift-card-part-owed.md, docs/memory/erp/erp-order-part-payment.md
