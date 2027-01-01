---
name: order-invoice-kept
description: View Order's Refund and Cancel windows on an invoiced order, for staff who may not issue an invoice: the sentence that somebody who uses the ERP takes the invoice back
module: order_invoice_kept
---

## What do the windows say of the invoice to staff without the ERP right?
- The ERP is on, the order has an issued invoice and the reader may not write in the ERP (the store right alone, or "Read only (accountant)").
- Cancel window: "This order has invoice …. Cancelling the order does not change it: someone who uses the ERP has to cancel the invoice or issue a return invoice afterwards." An invoice of several orders is only returned, so its sentence names no cancel.
- Refund window, where the refund is an amount: "The return invoice for … is not issued here: someone who uses the ERP must issue it after the refund.", View Return's own sentence.
- Before #24139 neither window said anything: the invoice was read only for the ERP's people, and the order's document card that offers the next step is drawn for them alone. A cancelled or refunded order kept its whole invoice and nobody was told.

## Where is it?
- `pg_order_invoice_kept($order_id, $user)` (`includes/fn/order_invoice_kept.php`, loaded by view_order.php): number and `shared`, null for who issues invoices (`pg_order_invoice_writer()`).
- `pg_order_invoice_kept_cancel_effects()` puts the line in place of the `invoice` line of `pg_order_cancel_effects()`, which promises the document card.

## What of a refund by lines?
- The accountant who also has the store right chooses lines; that window says the same: `order-returns-refund-who-issues.md`.

Tests: `tests/order_invoice_kept_test.php`.

Related: docs/memory/commerce/order-cancel-box-effects.md, docs/memory/erp/erp-order-cancel-and-refund.md, docs/memory/ui/few-rights-after-december-hunt.md
