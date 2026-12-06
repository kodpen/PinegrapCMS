---
name: bug-hunt-areas-erp-invoice-recurring-late-fee
description: The bug hunt of ERP repeating invoices and the late payment fee (2026-12-04, PR #13162): two faults fixed, what was read clean and what was left
---

## Which area was hunted?
- ERP repeating invoices and late payment fee invoices: `erp_invoice_recurrences.php`, `erp_invoice_recurring_job.php`, `includes/erp/invoice_recurring.php`, `add_erp_late_fee_invoice.php`, `includes/erp/late_fee.php`, the "Late payment fee" settings card and the fee panel of Edit Account and the reconciliation screen.
- `edit_erp_invoice.php` (the "Repeat this invoice" card) was held by another PR and only read.

## What did the hunt's PR fix?
- A foreign-currency invoice's late fee was counted on base figures: paid in full at a lower rate it kept earning a fee on the rate gap; part-paid at a higher rate it stopped while money was owed (`erp/erp-late-fee.md`). The as-of date is capped at today.
- A repeat went on copying an invoice that was cancelled after it started (`erp/erp-recurring-invoice-source-cancelled.md`).

## What was read clean?
- The run: a date is claimed by a conditional UPDATE of `next_date`, so a job run twice or beside a list visit writes a date once; a failed write gives the date back only while it is still the moved one; the end date stops the repeat after its last date; a locked date is skipped with its reason.
- Month ends: the 29th-31st step to a short month's last day and back (`erp-recurring-invoice-day.md`); a new repeat never starts in the past.
- The copy: lines with their prices, discounts, VAT, second tax and withholding; currency with the rate of its day (an issued copy refuses a missing rate, a draft waits).
- Late fee: day count from the day after the due date or the last charged day, payments and returns on their own dates, a paid-on-time invoice left out, fee invoices earn no fee, one waiting draft per account under a lock.

## What was left?
- A repeat's copy takes the account's payment term for its due date, not the source invoice's own gap between issue and due date.
- A draft return lowers what the fee is counted on, as it lowers the open amount.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-recurring-documents.md, docs/memory/erp/erp-late-fee.md
