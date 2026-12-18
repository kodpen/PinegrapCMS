---
name: accounting-sync-hunt
description: Bug hunt of the accounting sync (2026-11-29): the queue, the Events card, Xero's and QuickBooks' drivers and providers; the two faults fixed, what read clean
---

## What was read?
- `includes/fn/accounting_sync.php`, `accounting_sync_log.php`, `accounting_sync_xero.php`, `accounting_sync_quickbooks.php`, the Xero and QuickBooks providers and purposes, and where rows are written (`pg_order_mark_paid()`, `pg_order_complete()`, `erp_event()`, the ERP issue and cancel paths that announce them).
- Area named in a hunt round (`bug-hunt.md`) (`accounting-sync`).

## What was fixed?
- A sale held as not ready (a tax rate not matched, the accounts not chosen) showed only "Waiting to be sent" on the Events card: the hold counts no attempt, and the card showed a waiting row's reason only after an attempt. The reason is now shown for every waiting row (`pg_accounting_sync_log_item()`, `accounting-sync-log.md`).
- A 401 from Xero or QuickBooks after the token was renewed (or the driver's own "not connected to this organisation") failed the row at once, one row a pass, each needing Try again, while the connection was at fault. A 401 now waits 15 minutes with no attempt counted (`pg_accounting_sync_after_attempt()`, `accounting-sync-queue.md`).

## What read clean?
- The claim before a call, the retry and backoff, the idempotency key, the refund scan's cursor, the ERP cancellation putting a row back, the Xero credit note kept before its payout, QuickBooks' void and delete with the current SyncToken, the call spacing of both drivers, the daily alert's claim.

## What was not tried?
- No call to Xero or QuickBooks (no test keys) and no database run: unit tests of the pure parts only.

## What did the second hunt (2026-12-18) cover?
- QuickBooks' and Xero's drivers, the queue, the log and the settings fold, read again for a record sent twice, lost or with a wrong amount or tax.
