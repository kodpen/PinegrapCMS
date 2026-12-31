---
name: erp-opening-lines-hunt
description: Bug hunt of an account's opening balance entered in lines (entry, aging, payment, correction, reminders, PR #23888): four faults fixed, what read clean, what was left
module: erp_opening_lines, erp_opening_lines_form, erp_opening_line_reminder
---

## What was fixed (PR #23888)?
- Late payment fee: money on the account that is on no document covered an invoice although an older line was open, while the reminders and the letter set it against the oldest first. 100 received beside a line of 100 and an invoice of 200 gave a fee of 3.33; put on the line, 5.33. It is 5.33 both ways now (`erp_late_fee_covered()`, `erp-late-fee.md`).
- A date that cannot be read (29 February of a year without one) was told "Enter the date of the old document." or "The due date is not before the date of the document." It says "Please enter a valid date." now.
- A receipt's allocation refused on a line did not say on which: with two refused, one nameless sentence stood there. It begins with the line's number now, as with an invoice.
- ERP Dashboard: "Due within 7 days" and the rows of "Receivables by age" counted lines and opened the invoice list, which shows none. They open the aging report while a line is in the figure (`erp_opening_lines_list_url()`).

## What read clean?
- On a sandbox, after each step the same open amount in the aging report, My Invoices, the order warning, the menu count, the dashboard, the letter's sentence and the reminders' list; a line due yesterday, today and tomorrow.
- The steps: a payment on one line and a half, cancelled again; a correction refused while money is on the line and done after; two lines with one number; a credit; euro lines paid at other rates; a supplier; an account that is both; a bounced cheque; an allocation taken back after the period was locked; money given back.
- 500 lines: saved in 0.13 s, all readers together 0.08 s.
- The account's currency cannot change once it has lines; accounts are neither merged nor deleted.
- Entry, "Change", receipt, aging, account and dashboard at 1,440 and 390 px, light and dark.

## What was left?
- The day the lines were booked on cannot be corrected (issue #23898).
- In another currency the exchange difference is written when the account's position comes to zero, not at each line that is paid. Until then the balance differs from the open lines by it.
- The notice after a bounced cheque counts the invoices it opened again, not the lines.

Tests: `tests/erp_opening_lines_test.php`, `tests/erp_opening_lines_overdue_test.php`.

Related: docs/memory/erp/erp-opening-balance-lines.md, docs/memory/erp/erp-opening-lines-overdue.md, docs/memory/erp/erp-late-fee.md
