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
- Received (`pg_return_received()`): the receipts on the order's invoice, what gift cards and store credit gave, less what earlier refunds of the order gave back. Money a return freed and staff put on another invoice since still counts; a remainder the shop closed does not, and is not asked for either.
- Owed for the goods kept: the order's total less the lines of this return and of the refunded returns before it, with their tax (`erp_order_refund_value()`). A piece a return invoice carries is counted once. Units a refund by lines gave back count too (`counter-sale-refund-by-lines.md`). Shipping comes off only when a return invoice gives it back.
- Payment money goes back first, then the gift card part.

## Which orders does it hold for?
- An Offline Payment order with a receipt on its invoice that does not cover the total, and a counter sale paid in part or not at all.
- An invoiced order whose transfer has not arrived while gift cards or store credit paid a part (`pg_return_gift_card_alone()`, #23157). 98.75 with 30.00 by card, 39.18 back: 59.57 is kept, so 0.00; all of it back: 30.00. Before, the card part was offered whole while the goods kept were unpaid.
- Not such an order without its invoice: no return invoice would take the goods off what is owed, so the card part is still offered.
- Not an order paid in full, an order on the customer's account (`order-return-on-account.md`), or any order while the ERP is off: no receipt is known there.

## Who asks for the figure?
- `pg_return_refund_most()` (pure) gives it to `pg_return_refund_plan()`, whose `part` is null for every other order; the Payment Refund card, the save under its lock and the API's check all read the plan. The save works it out again and takes nothing from the form.
- The card names both amounts and links to Record a Receipt when the rest did arrive.
- A refund of 0.00 is still recorded: its return invoice takes the goods off what is owed.
- Goods kept leave the order's commission alone (`pg_return_refund_completes_order()`).

## What do the order's screens say after such a refund?
- Money went back only beyond the goods kept, so nothing is still to be paid: `pg_order_part_payment()` gives `left` 0. View Order and the orders list still read "Partially paid", and no sum is asked for on the panel, in print or on My Account.

## Can goods of a partly paid order be exchanged?
- Yes, once more was received than the goods kept come to: only that part pays the new order (`orders.return_paid`), the rest is asked for on it. 2,000.00 with 1,700.00 received, 500.00 exchanged: 200.00 pays, 300.00 is left.
- Such a return is finished with the exchange, though it paid less than the goods are worth (`pg_return_exchange_settled()`): what was never received is not owed back. Before, it stayed open with nothing left to do.
- Received up to what is kept (1,500.00 or less there): refused, and the card names both amounts. Before, it said that the return had no money left to give.
- Issue the return invoice first: until then the first order still asks for its 300.00 too.

Tests: `tests/return_refund_part_paid_test.php`, `tests/return_exchange_card_test.php`.

Related: docs/memory/commerce/counter-sale-returns.md, docs/memory/commerce/gift-card-part-owed.md, docs/memory/erp/erp-order-part-payment.md
