---
name: bank-currency-month-hunt
description: Bug hunt of one month of a lira firm with a euro and a dollar bank account (2026-12-28, #22990): statement to ledger, rate differences, locked month; what was fixed, read clean, left
---

## What was walked?
- A firm with TRY books, TRY, EUR and USD bank accounts and customers in each; November imported from CSV, suggested, recorded, matched, corrected and locked on a sandbox. Every sum was compared with SQL.
- 39 random runs of receipts, allocations, removals, cancels and closed remainders over balances, paid totals and differences.

## What was fixed?
- A line that names its customer or supplier left the invoice it pays open (`erp-bank-line-invoice.md`): with one open invoice of the amount on that account, Record for … now closes it.
- A line that names nobody took that invoice before the line that names the payer; now the named line has it.

## How is an invoice in euro closed when it is paid in dollars?
- Not by a dollar receipt: `erp_post_receipt()` wants the invoice's currency (#18665). Record a euro receipt for the invoice on the euro account, then a Transfer to the dollar account with the sum the bank credited. The dollar line then matches the transfer; the bank's rate shows as a realized exchange difference of the month. Tried: account, invoice and both bank accounts agree.

## What read clean?
- The same file twice adds nothing; two that overlap add only the new lines; two equal fees of one day both stay.
- Decimals: `1.736,00`, `1,736.00`, `1 736,00`, `1'736.00`, `1736.5`; `1.736` alone is asked.
- Currency: a file of another currency is refused by its column, its heading or the title above the table; mixed lines are left out and counted; `$` in a euro account is asked.
- Own transfer at the bank's rate: both statements match its two legs, a day apart too, and neither is offered for recording.
- One payment for three invoices, a payment short of the fee closed as a remainder, a fee as an expense: account 0 in both currencies, each invoice its own difference.
- Undoing: a receipt on the wrong account cancelled, the line reopened and recorded again; a cancelled receipt of three invoices takes back each difference.
- After the lock date: recording and cancelling in the month are refused; an allocation added or taken off stands on the first open day and the balances as of the lock date do not move.
- The net profit's exchange difference is the sum of the ledger's rows and the transfer's.

## What was left?
- Aging's Unallocated column takes the account's average rate, by design (`erp-money-on-account.md`), so open less unallocated can differ a little from the balance.
- A receipt split over invoices can carry 1 kuruş more or less than its parts together, by rounding; balances are not touched.
- Tests: `tests/erp_bank_line_named_invoice_test.php`.
