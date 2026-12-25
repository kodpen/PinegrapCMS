---
name: erp-order-waits-again
description: A paid bank transfer order goes back to awaiting payment when its ERP invoice stops being paid, or by hand with Take Back Payment Received; gates, refusals, what stays
module: order_status
---

## When does a paid order wait for its payment again? (#17597)
- `pg_order_unmark_paid()` (`includes/fn/order_status.php`) sets `paid_at` 0 on a paid `Offline Payment` order, or one whose card the store charged by hand (`commerce/card-to-be-charged.md`), that is `complete` or `exported`, with its own Site Log line. What ran at the payment stays; a sent order goes back too.
- `erp_invoice_refresh_paid()` calls it when the invoice leaves `paid` (cancelled receipt, removed allocation, bounced cheque, cancelled return), also when staff had marked the order. A cancelled order keeps `paid_at` (its refund owed reads it), as does one whose invoice was returned in full. Before, the order stayed "Paid".
- By hand: three-dots menu › Take Back Payment Received (`submit_undo_paid`, the right of Payment Received). `pg_order_payment_undo_refusal()` refuses an order that is cancelled, refunded or returned (`pg_order_has_return()`), or neither a paid transfer nor a card charged by hand.
- Its question names an ERP invoice that still reads paid, and warns when the sweep below may cancel the order.

## Where is the order named?
- The receipt screen (`erp_receipt.php`): the cancel dialog and the Remove question name it (`erp_txn_orders_to_wait()`), the result links to it (`erp_orders_waiting_text()`, by the viewer's order right). The invoice and cheque screens do not name it; the Site Log does.

## How is it tested?
- `tests/order_unmark_paid_test.php`: the ERP part on SQLite in its own process, the refusals and texts as pure functions.

Related: docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/erp/erp-receipt-corrections-and-gift-card.md, docs/memory/workflow/decisions-made-product-278.md
