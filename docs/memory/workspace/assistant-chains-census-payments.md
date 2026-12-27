---
name: assistant-chains-census-payments
description: Census of assistant chains, money received on an invoice and late payers: receipt, its cancel, reminders, statement, reconciliation letter, late fee; the functions and what is missing
---

Read in code on 2026-12-26, not tried: findings, not rules. Paths are under `pinegrap/`. No kind reaches any line of this file.

## A payment received against an invoice?
- "Record a Receipt": `erp_post_receipt()` (`includes/erp/cash.php`), `direction` collection, with `invoice_id`, a till (`cash_account_id`), amount in minor units and date. `payment` is money going out: a step fixes the direction.
- Refuses: amount 0, no active till, a locked period, a future date, an invoice of another account, a draft, cancelled or closed one. What is over stays on the account.
- Right: `validate_erp_access()` with `cash` and `write`. `$viewer['erp_cash']` holds the first in the Workspace; no kind asks it yet.
- When it closes the invoice, `erp_invoice_refresh_paid()` (`includes/erp/settlement.php`) marks an order paid by transfer or by hand as paid, and that mails the buyer.
- Way back: `erp_receipt_cancel()` with a reason, by reversing rows; the invoice opens and the order waits again. `erp_settlement_remove()` takes back the allocation alone.
- A step has to choose the till: the screen's person picks it.

## A reminder to each late payer?
- There is no button. `erp_overdue_check()` (`includes/erp/notify.php`), from its job and the ERP dashboard, runs `erp_overdue_notify_customers()` over all.
- For each account that one calls `erp_overdue_notify_customer()`, which mails one letter, in the account's language, and stamps `customer_notified_at`. Passed over: an account that asked not to be written to, one with no valid address, an invoice whose order is paid, a document already mailed at that notice. It is silent unless the store's switches are on (`ERP_OVERDUE_NOTIFY_CUSTOMER`).
- `erp_overdue_notify_customer($account_id, $documents, $now)` sends no text message and does not ask the store's switch; which documents it names is the caller's choice. `erp_overdue_customer_address()` says whether the account can be written to.
- The stamp also holds back a later notice (`erp_overdue_customer_mail_owed()`, tried 2026-12-27): a mail sent before the first notice takes that notice's place, and one sent after the first notice takes the second's, whenever it went.
- A late invoice can be put off with `erp_overdue_snooze()`; a reminder by hand leaves such an invoice out.

## The account's statement as a PDF?
- `erp_account_statement()` (`includes/erp/ledger.php`) gives the rows; no PDF is made of it, the screen is printed by the browser.
- The nearest: `erp_reconciliation_send()` (`includes/erp/reconciliation.php`), "Send the letter", mails a PDF of the balance at once, in the account's language, and keeps it. Refuses a bad address, no sender, no PDF library. The caller names the address. `erp_invoice_pdf()` turns any such HTML into a PDF.

## A late payment fee?
- `erp_late_fee_draft()` (`includes/erp/late_fee.php`) makes a draft invoice, or gives back the one that waits (`created` false). Refuses when nothing is to be charged. Way back: delete the draft.

## Can the chains be put together today?
- None. The payment needs its kind; the late payers have their sender for one account and need a card, then a card of rows, each applied alone, as CHN9 does for orders.

Related: docs/memory/workspace/assistant-chains-census.md, docs/memory/workspace/assistant-chains-census-invoices.md
