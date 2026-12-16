---
name: erp-late-fee-hunt
description: Bug hunt of the ERP late payment fee (includes/erp/late_fee.php, the Late payment fee card): the typed percent fixed, what read clean
---

## What was fixed?
- The Late payment fee card's two boxes (Monthly rate (%), the fee's tax rate) are read by `erp_late_fee_percent_in()`: digits with either decimal mark, spaces, and one % before or after the figure (2 %, %2, % 1,5). A minus, a letter, a bare % or two % signs are still refused.
- Before, any % or inner space was refused, and the card said "The monthly rate runs from 0 to 50." for a rate of 2 typed as 2% or %2 (tests/erp_late_fee_percent_test.php).

## What read clean?
- `erp_late_fee_for_invoice()`: reductions on or before the start day, after the as-of date, overpayment, a later-dated cheque or return (charged up to its own date).
- `erp_late_fee_account()`: invoices paid in full before the period are left out, fee invoices earn no fee, drafts and cancelled fee invoices charge no days, the as-of date is capped at today.
- `erp_late_fee_draft()`: the waiting-draft look and the write under the account's lock; the draft is in the base currency, dated today.
- The repeating invoice run (`includes/erp/invoice_recurring.php`) was read alongside: the claim on `next_date`, the give-back on a failed write, the period lock skip and the cancelled source stop read clean.
