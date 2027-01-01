---
name: accounting-sync-changes
description: Accounting sync after a record was sent: a receipt's money moved, a payment taken back, a cancel that gave the money back, a refund that came back; how each is undone and made again
module: accounting_sync_changes
---

## What does a moved allocation do (ERP on)?
- Every place that puts a receipt's money on an invoice or takes it off calls `erp_event_receipt_allocated($cash_id)` once committed: the receipt's and the invoice's screen, the API, a deposit set against a document, the automatic receipt tied to a later invoice, a bounced cheque. `pg_accounting_sync_receipt_changed()` writes the receipt's row or puts it back.
- The driver takes the receipt's payments back and makes them as it settles now (Xero one a settlement, QuickBooks one Payment). Nothing settled: none is made, the row ends sent.
- An invoice without a row (issued before the connection) is left out; it held the whole receipt back for good before.
- The order card's "Cancel the invoice" is not hooked itself: the invoice's cancellation puts back every receipt of its orders (`pg_accounting_sync_invoice_freed()`).
- Money a return freed on an invoice (`over_allocated.php`, `refund_elsewhere.php`) tells nothing: the credit note carries it in the books.

## In which order is a paid invoice voided at Xero?
- Xero voids no paid document. `pg_accounting_sync_xero_payments_first()` reads its Payments, puts the rows that hold them back and waits a minute (15 when that row failed). A credit note the same: its payout is taken off and goes on the return written instead.
- Before, the void failed for good, and the new invoice of a restored order was never paid there.
- A refund paid out after its invoice was cancelled writes no row: its payment was taken back already.

## What of an order that changed (ERP off)?
- `pg_accounting_sync_queue_orders()`, from the general job, reads the orders changed since its last pass (`orders.last_modified_timestamp`, place kept in `data/temp/accounting_sync_orders.txt`, 200 a pass) that have a sale row, so every door is covered. The first pass only sets the place: an order changed before it stays as the books have it.
- Payment taken back (`paid_at` 0): the sale goes (Xero: payments deleted, invoice voided; QuickBooks: SalesReceipt deleted). Paid again: sale and payment are made again.
- Cancelled with `refund_status` `refunded` and money no `order_refunds` row holds (a void, "Mark refund as processed"): one refund, row (`refund`, `orders_cancelled`, the order), of `pg_order_cancel_refund_owed()`'s payment part. It takes the rest of the sale's own tax, so the two come to 0.
- A refund that came back (`refund-came-back.md`, amount 0): taken back; sent again: made again. The same for a void that failed later.
- Measured with 60,000 sales (sandbox, 2027-01-01): under 1 ms with nothing changed, 20 ms for 200 orders. (confirmed 1, 2027-01-01)

## What keeps the second record apart from the first?
- A record taken back leaves `voided:<id>` in `sync_token`; `pg_accounting_sync_operation()` puts that id into the next key, as a service answers a repeated key with the first record.

## What was not tried?
- No live company. That QuickBooks deletes a SalesReceipt rests on its documented delete operation. A Xero payment reconciled with a bank line cannot be deleted: the row fails with Xero's words.
- A Xero sale or refund whose answer was lost and that is undone before its next try is not looked for.

Tests: `tests/accounting_sync_allocation_moved_test.php`, `tests/accounting_sync_order_changed_test.php`.
