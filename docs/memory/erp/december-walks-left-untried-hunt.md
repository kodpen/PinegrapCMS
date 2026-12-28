---
name: december-walks-left-untried-hunt
description: What the ERP hunts of 10 to 24 December 2026 named and did not walk, run on a sandbox (PR #22896): which line was run, how it came out, five faults fixed, what is still untried
---

## What was fixed? (PR #22896)
- An invoice from a quote, draft or order whose second tax the store no longer names dropped that tax without a word (`quote-revised-three-times-hunt.md`): `erp-tax-names-zones-and-second-tax.md`.
- With foreign currencies switched off again, a euro till took dollars one for one: `erp-foreign-till-switch-off.md`.
- The invoices CSV wrote the second tax twice, in VAT and in its own column: `erp-export-direction-and-dates.md`.
- The Invoices list printed both taxes under "VAT".
- An incoming e-invoice whose rate names `TL` lost the supplier's rate (`erp-edoc-incoming-hunt.md`).
- Asked: a typed invoice does not count orders on account against the credit limit, checkout and counter do (`erp-credit-alerts-deductions-hunt.md`), #22929.

## Which lines were run and came out right?
- Invoices, receipts, returns, cancels, cheques, expenses and transfers at random on 360 accounts, second tax on for half: VAT report, accountant's pack, tills, Cash flow, "Cash today" and expense totals agree.
- 1,872 PDF statements (624 accounts, three periods one after the other): each closing is the ledger's and the next one's opening, in the account's own currency too; the reconciliation letter says the same.
- Receipts CSV: per till and period it adds up to the till's receipts, payments and their cancels, 1,668 rows.
- Aging against the ledger on three days: what differs is a supplier's credit with no open purchase, or an invoice cancelled later, by design.
- A closed half-year: 1,289 figures unchanged after 660 later operations.
- Stock documents switched on or off between an invoice and its cancel or return: only what the invoice moved comes back.
- Stock and average cost over four random runs of purchases, sales, returns and cancels.
- Repeats: day 31, quarterly, yearly, an end date, an agreed price changed midway (the repeat keeps its own), withholding, two taxes, a restart (`erp-recurring-returns-hunt.md`).
- A bill with tax withheld, paid in two parts (`translation-agency-hunt.md`); a supplier's late fee and its draft (`erp-api-reports-hunt.md`).

## Which lines were struck?
- A later fix or decision covers them: `erp-settlement-change-day.md`, `erp-own-debt-covers.md`, `erp-zero-invoice-paid.md`, `erp-till-opening-lock.md`, `erp-till-below-zero.md`, `erp-late-fee-left-out-days.md`, #19398, #19399.
- A line scanned twice in a count (owner's rule), drafts of a cancelled purchase order (a product choice), missing features.

## What is still untried, and why?
- Whatever needs a real provider: İşbaşı's own VAT total, unclear answers, a deleted record.
- Two requests in one instant: a supplier opened twice from two e-invoices, a signature against a cancel, a failed save on Edit Account.
- A purchase move that waits while a count is applied: only a crash between two steps leaves one.
- An incoming e-invoice in lira with `TL` was tried on the rate's function alone; the sandbox's home currency was USD.
- A due date before the expense date: read, it only shows Overdue at once.

Related: docs/memory/workflow/bug-hunt.md
