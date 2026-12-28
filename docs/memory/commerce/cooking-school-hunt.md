---
name: cooking-school-hunt
description: Bug hunt of a cooking school's season (2026-12-28, #22969), from the gift voucher to the month's report: answers of a returned place, store credit after a till paid back; read clean, left
---

## What did it fix?
- A guest's place returned and refunded: View Order, Print Order and the orders export still listed that guest's allergies and menu like the others'. Now marked "Returned" (`order-made-form-record-state.md`).
- A cancelled order whose money a till had paid back was given the same money again as store credit (`refund-credit-after-till.md`).

## What was tried and is right?
- Two friends on one order with an answer each: cart, voucher part, tax, receipt, mail, tickets, places, the door's list.
- One friend's place returned: which ticket is void, store credit for it, the place free, the waiting list's mail. "Move to another date".
- A course of six evenings, part by voucher and the rest in two receipts: the invoice, the order paid only with the second, the cancel, the invoice's cancel, the refund step.
- An order wholly paid by voucher: returned, and cancelled and restored (tickets and voucher money).
- A part-paid order cancelled with its invoice, a part paid back from the till, the rest offered as store credit; restored.
- A date of the evening removed: how many places and mails the question names, the mail, the order's note.
- A firm's evening: quote, 12 heads changed to 10, a deposit on the account, the invoice made from the quote; its card names the deposit still to be tied to it.
- In the site's second language: event page, cart, receipt, the mails of a removed date and of a cancelled order.
- Tax Report and gift card balances; the customer's order page and View Order at 390 px.

## What was only read?
- `counter_sale_event.php`, `customer_order_cancel.php`, `order_reorder.php`, restore, the gift cards a refund by lines stops.

## What was not walked?
- A set for two with shop goods beside a class, the video lessons and certificate, the review request: only the memory of the earlier hunts was read.

## What was left?
- The customer's order page, the packing slip and the API's answers do not mark a returned guest's answers; the page's "Returns" block names the return.
- A cancelled order paid back wholly from the till but not marked refunded can still be restored: only "Mark refund as processed" closes it (`order-restore.md`).
- Such an order restored after its invoice was cancelled shows no "Received so far": the money lies on the ERP account until the next invoice.

Tests: `tests/order_made_state_test.php`, `tests/product_form_pieces_test.php`, `tests/store_credit_refunds_test.php`. Related: `event-changed-after-sale-hunt.md`, `gift-cards-hunt.md`
