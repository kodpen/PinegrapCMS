---
name: erp-opening-balance-lines
description: An account's opening balance entered in lines, one for each old open document with its number, date and due date (Opening balances, "In lines"): aging, allocation, correction, step 11.0.456
module: erp_opening_lines, erp_opening_lines_form
---

## What is a line of an opening balance?
- Owner (2026-12-28): an account's opening balance may be entered as lines, one for each old document, because one amount has no due date and could not be aged or paid part by part.
- Architect (2026-12-28): a line has the old document's number (free text, never a number of this program's series, no e-document), its date, its due date, an amount and a side. The balance is the lines' sum. An opening in one amount stays as it is; no data step touches it.
- It is a row of `erp_account_transactions` with `kind = 'opening'` and `opening_number`, `opening_date`, `opening_due_date` filled. `doc_date` stays the day the books start, the same for all lines of an account. No row is written to `erp_invoices`.
- What tells a line from one amount is `opening_due_date` alone, so a line always has one: left empty, the line's own date is stored. Queries ask with `erp_opening_lines_sql()`.

## Where is it entered?
- Accounts, "Opening balances", "In lines" under an account without an opening (`erp_accounts.php?view=openings&lines_of=<account>`); more lines can be added there later. An account has lines or one amount, never both.
- A line is dated on or before the opening day, is not due before its date and has an amount above 0; the side says who owes. An account in another currency has one rate for the save, typed or the recorded one of the day.

## How is it paid?
- On the receipt's or the payment's own screen the open lines stand before the open invoices ("Allocate to open invoices"); a posted id below zero is a line. `erp_opening_line_allocate()` asks what an invoice's allocation asks: cancelled, cheque, held deposit, account, side, currency, what is open, what the movement has left.
- `erp_settlements.opening_txn_id` holds the line's ledger id and `invoice_id` is 0. `erp_settlement_write()` refuses a row that names both or neither. What is paid of a line is always the sum of its allocations; nothing is cached.
- Removing an allocation, cancelling the receipt and a bounced cheque free the line as they free an invoice.

## How is it corrected?
- "Change" at the line: number, dates, amount and side, by the rules of `erp-opening-balance-correction.md` (period lock, log line with the old and the new). It is refused while money is on the line and names the receipts. 0 means nothing was owed.
- The opening day is changed for all lines together: `erp-opening-lines-day.md`.
- `erp.accounts.update` refuses `opening_balance` for an account with lines, not `opening_date` alone.

## Who reads the lines?
- The aging report, its CSV and API, the dashboard's Receivables and Payables: `erp_opening_lines_joined()` puts the open lines among the invoices. The invoice list does not show them, so such an account's figures are not linked to it.
- What money is unallocated: `erp_aging_unallocated()`, `erp_account_open_deposits()` and the late fee's history (`erp_held_money_histories()`) count a line as an open document; the fee sets that money against an older line first (`erp-late-fee.md`).
- The overdue reminders: `erp-opening-lines-reminders.md`.
- The statement names each by its number and due date; the receipt's paper lists it with its number.
- A receipt in the API: `settlements[].opening_line_id`, with `invoice_id` 0. Allocating to a line through the API is not there.
- Xero and QuickBooks are sent a receipt's allocations to invoices only.

## What does not read them yet?
- The cash forecast and the account import. An opening in one amount cannot be split into lines yet.

Tests: `tests/erp_opening_lines_test.php`, `tests/erp_settlement_change_day_test.php`.

Related: docs/memory/erp/erp-opening-lines-overdue.md, docs/memory/erp/erp-opening-balance-correction.md, docs/memory/erp/erp-settlement-change-day.md, docs/memory/erp/erp-aging-and-due-date.md
