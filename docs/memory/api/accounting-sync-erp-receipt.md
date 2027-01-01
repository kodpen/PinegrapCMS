---
name: accounting-sync-erp-receipt
description: Accounting sync, ERP on: a receipt settling several invoices, QuickBooks' one Payment with a line per invoice, Xero's Payment per settlement, where their ids are kept, the void (#16955)
module: accounting_sync_xero, accounting_sync_quickbooks
---

## Which invoices does a receipt pay?
- Every settlement of the receipt: `erp_settlements` through `erp_account_transactions` (doc_type collection or payment, doc_id the receipt), oldest first, those of an amount (`pg_accounting_sync_receipt_settlements()`, shared by both drivers). Until #16955 only the first was read (`ORDER BY s.id LIMIT 1`), so the other invoices stayed open in the service.
- Every invoice that has a row must be in the service first, else the row waits 15 minutes and nothing is sent; one without a row is left out. A receipt that settles none sends nothing; money paid back on an order: `accounting-sync-refund-payout.md`. Money moved later: `accounting-sync-changes.md`.

## What does QuickBooks get?
- One Payment: a `Line` per Invoice (`LinkedTxn`, the amount settled; two settlements of one invoice are one line), TotalAmt their sum, requestid `create` (`pg_accounting_sync_quickbooks_payment()`).
- The first invoice is read for CustomerRef and CurrencyRef; an invoice of another customer is refused by QuickBooks with its words.
- A cancelled receipt voids that one Payment.

## What does Xero get?
- Xero pays one invoice per Payment: one Payment per settlement (`pg_accounting_sync_xero_receipt_payments()`). The first settlement's Idempotency-Key is `create`, as a receipt of one invoice always had; each other's `create-<settlement id>`.

## Where are Xero's payment ids kept?
- The first settlement's PaymentID goes to the row's `sync_token` as soon as it is made, and is the row's `remote_id` once all are made; a retry sends only the ones not made.
- Each other settlement's PaymentID is a pairing: kind `payment`, local_table `erp_settlements`, local_id the settlement, `sync_token` the receipt id. A cancelled receipt's `erp_settlements` rows are deleted (`erp_txn_unsettle_all()`), so the void finds the pairings by the receipt id.
- These pairings are rows of kind `payment`, kept as sent; the Events card and its daily counts leave them out (`local_table <> 'erp_settlements'`, #16981): a receipt is one Payment line there. Until #16981 each extra Xero payment showed as one more unlinked Payment and was counted as sent.

## How is a cancelled receipt undone in Xero?
- Every payment DELETED: the other settlements' first, the row's own last, whose answer ends the row (`pg_accounting_sync_xero_receipt_voids()`); keys `void-<settlement id>` and `void`. A deleted one's pairing loses its `remote_id`, so a retry deletes only what is left. Cancelled half sent: what was made is deleted.

## What was not tried live?
- No QuickBooks or Xero sandbox call. Tests: `accounting_sync_receipt_settlements_test.php`.
