---
name: accounting-sync-overview
description: The accounting sync (Xero, QuickBooks) as a whole: what is sent with the ERP on and off, which memory and code file holds which part, how a new kind of record is added
---

## What is it?
- The site's sales, payments and refunds go out to Xero or QuickBooks, one service at a time; nothing comes in. The rules that bind every part: `accounting-sync-rules.md`.
- ERP off: paid orders, their payments and refunds (`order_refunds`) are the source. ERP on: its sales invoices, return invoices and receipts are.

## Which file holds which part?
- The queue (table `accounting_sync`), what writes a row, retries, the key against a second record: `accounting-sync-queue.md`, `includes/fn/accounting_sync.php`.
- The drivers: `includes/fn/accounting_sync_xero.php`, `accounting_sync_quickbooks.php`. Both read the same shares and lines.
- What failed, Try again, the daily alert: `accounting-sync-log.md`, `accounting_sync_log.php`.
- A record that changed after it was sent: `accounting-sync-changes.md`, `accounting_sync_changes.php`.

## Which parts are for the ERP off?
- At which tax a refund goes: `accounting-sync-refund-lines.md`, `accounting_sync_exchange.php`.
- What a return paid of an exchange order: `accounting-sync-exchange.md`, the same file.
- Gift card products and the Gift cards account: `accounting-sync-gift-cards.md`.

## Which parts are for the ERP on?
- A receipt that settles several invoices: `accounting-sync-erp-receipt.md`.
- The payout of a refund as the payment of its credit note: `accounting-sync-refund-payout.md`, `accounting_sync_payout.php`.

## Which are for both?
- Lines marked "Paid on the customer's behalf" and their account: `accounting-sync-on-behalf.md`.

## How is a new kind of record added?
- A row kind written by `pg_accounting_sync_write()`, an answer in both drivers, its name in the log (`pg_accounting_sync_log_item()`), and a case in the books in memory: `tests/helpers/accounting_exchange_run.php`, `books_stand_in.php`.
- No part was tried with a live company; each file says what rests on the services' documents alone.

Related: docs/memory/commerce/accounting-sync-hunt.md, docs/memory/commerce/accounting-after-december-hunt.md
