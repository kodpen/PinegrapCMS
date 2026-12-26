---
name: erp-lock-order
description: The one order in which ERP writes lock their rows (tills, invoices, series, account), why the balance updates name their index, what a wait that runs out says, and the deadlocks still open (#17603)
---

## In what order does an ERP write lock its rows? (#17603)
1. The record the step starts from: cheque, expense, bank statement.
2. Tills (`erp_cash_accounts`), all of them at once.
3. A bank statement line; the till movement (`erp_cash_transactions`) of a receipt being cancelled or allocated.
4. Invoices, all of them at once; a return's own invoice together with the return.
5. The number series (`erp_next_number()`), a receipt's too; a step that locks the account itself before `erp_post_receipt()` calls `erp_receipt_series_lock()` first.
6. The account (`erp_accounts`), then its ledger rows, settlements, stock costs, the order.
- `erp_lock_rows($table, $ids)` (`includes/erp/ledger.php`) locks rows by ascending id. `erp_account_post()` and `erp_cash_post()` call it for the account and the till before they insert.
- A step that posts to an account and then changes an invoice locks that invoice first, before the post.
- No step posts to two accounts: a cheque passed on posts only to the new account. One that did would lock both in one call.

## Why before the insert?
- The balance update reads every movement of the account or till under a shared lock. With the insert first, each of two requests held a new row the other had to read, and one was refused with "Deadlock found when trying to get lock".

## Why do the balance updates say FORCE INDEX?
- With few accounts or tills the server reads the whole table instead of `idx_statement` / `idx_book`. The update then waits for movements of other accounts, whose requests hold other locks, and deadlocks again.

## Why are some reads made before the transaction, or without FOR UPDATE?
- The first plain read of a transaction fixes what later plain reads see. `paid_total` is a plain sum, so all locks come first; the invoices of a receipt being cancelled are listed before the transaction starts.
- The reversal of a receipt (`doc_type = 'cancel'`) is read without a lock, under the till's and the receipt's. A locking read that finds nothing locks the gap, and two cancels in different tills each waited for the other's gap.

## What does a request say when its wait runs out?
- `erp_lock_rows()` returns false and the save rolls back with "Another entry for the same account or till is still being saved; try again in a moment." No number is used up. There is no automatic retry of a save.
- A wait for the number series has its own sentence (`erp_number_error_text()`, erp-series-clash.md).
- Outside a transaction the lock ends with its statement.

## Who refreshes the balance after an exchange difference?
- `erp_fx_post_difference()`, `erp_fx_reverse_entries()` and `erp_fx_square_write()` themselves. An allocation, or its removal, posts nothing else to the account; before, its balance stayed off by the difference until the next posting.

## Where can a deadlock still happen?
- Not between new drafts, nor the first documents of a new series or year (#17596, `erp-document-numbering.md`).
- A purchase beside a purchase return, or a cancel of either, with the same products in another line order: `erp_product_costs` is locked line by line (`erp_stock_record()`).

Tests: `tests/erp_lock_order_test.php`. Related: erp-receipt-rate-and-invoice-lock.md, erp-invoice-settlement.md
