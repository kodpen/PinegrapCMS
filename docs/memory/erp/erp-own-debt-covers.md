---
name: erp-own-debt-covers
description: What the firm owes an account on due purchase invoices covers its overdue sales: reminders, late payment fee, letter, My Invoices, Aging; the order, the days, what is not due
---

## What does the firm's own debt cover?
- An account that is customer and supplier is not reminded of, or charged a late fee for, what the firm owes it itself (architect, 2026-12-26). First the money the account holds (`erp-money-on-account.md`), then its purchase invoices that are due, the one due first before the next, each currency by itself. Due today is due; a purchase not due yet covers nothing.
- What the firm paid ahead without naming an invoice is taken off its purchase invoices first: money sent is no debt.
- Before, a supplier who was owed 700.00 got a reminder and a late fee for 600.00.
- Nothing is allocated and no document changes. Code: `includes/erp/own_debt.php`, `erp_own_debt()`; the ledger is read only when an account has both an open sale and a due purchase.

## Where does it count?
- Everything a document is spared by held money: mail, text message, collection task, `erp.invoice.overdue`, the stamp. With no stamp it is new again once the purchase is paid or cancelled. Part cover: the documents are listed and the rest is asked for.
- The customer reads the sum alone (reminder, My Invoices, the invoice's e-mail, the letter); the staff's digest and the "Overdue reminders" card of Edit Invoice name the purchase invoices.
- Aging: "We owe, due" under an account's total, never off it; a column of the CSV, `own_debt` in the API and on the ERP Dashboard's overdue accounts. Nothing on the purchase side.

## How does the late fee count it?
- Day by day from the books, nothing is stored: `erp_held_money_day_sums()` gives the due debt of each day from the due dates, payments and returns. A purchase paid or cancelled today covered the days before, and they are never charged afterwards; a cancelled one is read for that (`erp_own_debt_cancelled()`).
- Limit: a purchase's due date changed later moves the past days of a fee not yet written. A fee invoice and a waiting draft keep their figures, and the days an issued one charged are closed (`late_fee_through`).
- The panel, the draft's notes and the API (`own_debt`, `own_debt_off`) say what it took off after the money.

## Do the letter's figures add up?
- Open invoices less the money held, less the due debt and less "The balance also counts ... not due yet" are the balance. The box with the balance and the deposits is as before (`erp-reconciliation-two-sums.md`): it is the ledger's net, due or not.

Tests: `tests/erp_own_debt_test.php`. Related: docs/memory/erp/erp-held-money-named.md, docs/memory/erp/erp-late-fee.md, docs/memory/erp/erp-overdue-reminders.md
