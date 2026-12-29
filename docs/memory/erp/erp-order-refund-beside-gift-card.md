---
name: erp-order-refund-beside-gift-card
description: "Refund of the money" of an order paid partly by gift card or store credit: the card part is taken off what the invoice is still worth, so a return offers the payment money it gave back (#23338)
---

## How much payment money does the order's card offer after a return?
- The invoice carries the whole sale, the receipts the payment money alone. What the cards still pay of it (the invoice's `gift_card_total`, by the share no return gave back) comes off its worth first: `erp_order_flow_money_worth()`. The rest is what money still has to cover.
- Why: a return gives payment money back first, then the card part (commerce/return-refund-part-paid.md), so the goods kept stand on the card part.
- 600.00 by 300.00 card and 300.00 transfer, 200.00 back: 200.00. 400.00 back: 300.00 and 100.00 to the card. Transfer of 300.00 not come, or 100.00 of it and 200.00 back: nothing.
- Before, the whole of what the goods kept came to was taken off the money: "Nothing is owed to the customer" after the first, 100.00 after the second.

## What was right already?
- A cancelled order whose invoice is cancelled or returned in full (its worth is 0), and a refund given as store credit.

## Who says what goes back to the card?
- The return's Payment Refund card before the refund, the cancelled order's notice on View Order. The ERP step names payment money alone: no till gives a card part back.

## What was walked? (2026-12-29)
- Paid in full, in part, not at all; one, two and three pieces back; refund by hand and as store credit; cancelled with the invoice cancelled or returned; exchanged for less, the same and more, then cancelled. Never more than was paid.

Test: `tests/erp_order_refund_beside_gift_card_test.php`.

Related: docs/memory/erp/erp-order-cancel-and-refund.md, docs/memory/commerce/gift-card-part-owed.md
