---
name: erp-restored-order
description: A cancelled order restored after the ERP answered the cancel: money paid back from the order's card, an invoice returned in full, the new invoice and the receipt that closes it (#23946)
module: order_restore_erp
---

## Is an order restored whose money was paid back from the ERP card?
- Architect (2026-12-31, channel message 14000): not when all of it went back; Restore Order refuses with the sentence of a full refund. It is another door of the owner's decision in `docs/memory/commerce/order-restore.md`. Before, `orders.refund_status` knew nothing of that payment and the order came back as paid.
- One reader, `erp_order_paid_back()` (`includes/erp/order_restored.php`), asked by `pg_order_restore_refused()`. It counts the payments recorded for the order (`erp_cash_transactions.order_id`), against the receipts of its invoice, as the card does; never another payment to the customer. An order without an invoice has none.
- A part went back: restored, and the question and the answer name the sum. Its payment pill goes on reading "Paid", as nothing is written on the order; View Order names the sum under the payment (`docs/memory/commerce/order-view-erp-paid-back.md`).

## And one whose invoice was returned in full?
- It goes the way of a cancelled invoice: the restore sets `orders.erp_invoice_id` to 0 (`erp_order_returned_invoice_free()`), the question says that a new invoice is needed, the card shows the return invoice and offers "Issue the Invoice" again. Before, the card read done with the returned invoice and no new one could be made.
- `erp_invoice_of_order()` leaves out an invoice returned in full that the order names no more. That holds for every reader of an order's invoice; an order that still names it (refunded, never restored) keeps it.
- Nothing is issued by itself: the last invoice's status keeps the automatic one away (`erp_auto_invoice_decision()`), and no e-document is sent.
- An invoice that stands for several orders stays as it is. The restore says so (#24099): the order's part was returned in full, cancel the return invoice and the invoice counts the order again. Before, nothing was said: the card read done, the order could not be invoiced and its money was asked for nowhere (`erp_order_returned_share()`).

## What happens to the money and the stock?
- When the new invoice is issued, `erp_order_let_go_money_move()` takes the receipts off the returned one and ties them to it, and takes back what a gift card posted there (the new one posts it again). The account ends at 0. What cannot be moved is a Site Log line.
- An open delivery note of the returned invoice goes to the new one.
- The stock count is the number before the cancel, taken once: documents of an order move no count. The stock moves read out, in, out.

Tests: `tests/order_restored_erp_test.php`.

Related: docs/memory/erp/erp-order-cancel-and-refund.md, docs/memory/commerce/order-restore-says-missing.md
