---
name: accounting-sync-refund-payout
description: Accounting sync, ERP on: the payout of an order's refund goes as the payment of its credit note, found through the order the payout names; what is not guessed, what the past does (#23141)
module: accounting_sync, accounting_sync_payout
---

## How does a refund's payout reach Xero or QuickBooks with the ERP on?
- Architect (2026-12-28): as the payment of the credit note, found through the order the payout names (`erp_cash_transactions.order_id`). Only the sync reads it so: nothing in our own books is matched or written (`erp_receipt_invoice_refusal()` still refuses money against a return invoice).
- Until #23152 only money naming an invoice wrote a row: the credit note stayed open in the service and the clearing account read too high.
- Code: `includes/fn/accounting_sync_payout.php`, tests `accounting_sync_payout_test.php`. A row is written when the order's sales invoice of the same account stands and has a sale row in the service.

## Which credit note does a payout pay?
- The order's return invoices of the same account and currency, not draft or cancelled. Open = total less the ERP's allocations and the other standing payouts of the orders on it already given to it.
- `pg_accounting_sync_payout_choose()`: the one with exactly that much open (the oldest of two alike), else the only one it fits. Fits none alone or several: fails as unclear; more than what is open: fails with that reason.
- The choice is kept before sending: pairing kind `payment`, local_table `erp_payouts`, local_id the payout, `remote_id` the return invoice's id (ours). Never listed or counted as a send.
- Parts of a refund each become a payment of the same note. A gift card's part is no cash movement, so nothing goes for it and that much of the note stays open.

## In which order do they go?
- The credit note has a row but no id yet: the payout waits 15 minutes. No return issued yet, or a cancelled one: it fails with the reason, and issuing a return puts the order's failed payouts back (`pg_accounting_sync_payouts_of_return()`).

## What does each service get?
- Xero: a Payment of the CreditNote; PaymentID on the row as for a receipt. Cancelled: deleted.
- QuickBooks: a Purchase (Cash, from the clearing or bank account, EntityRef the customer) on the accounts receivable account of the memo's currency, then a Payment of 0 linking `CreditMemo` and `Expense`. None or several such accounts: fails with the reason.
- The Purchase's id is kept at once as `purchase:<id>` in `sync_token`, the Payment's in `remote_id`; keys `payout`, `payout-<return invoice id>`. Cancelled: the Payment voided, then the Purchase deleted, each forgotten once done.

## What about payouts from before the update?
- Listed once as failed with a reason, sent only by Try again on the Events card. No column tells them: the settings text `accounting_sync_payouts_from` keeps the newest `erp_cash_transactions.id` of before the rule (`pg_accounting_sync_queue_payouts()`, from the general job, or from the first new payout if that comes first).
- `pg_config_text_claim()` and `_save()` leave the request's kept value as it was: the new mark is read only after it is dropped from `pg_config_texts_kept()`.

## What was not tried live?
- No Xero or QuickBooks call. That QuickBooks takes a Payment with a total of 0 is from community posts, not Intuit's guide; refused, the Purchase alone still sets the clearing account and the customer's balance right, and the row fails with QuickBooks' words.
