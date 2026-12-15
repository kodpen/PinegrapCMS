---
name: erp-expense-form-currency-list
description: The expense change form keeps a stored currency taken off the ERP's list in its Currency box, so a plain save is refused instead of writing the figure in the home currency.
---

## What does the Currency box show for an expense in a currency taken off the list?
- With foreign currencies on, `add_erp_expense.php` draws the box with `erp_invoice_form_keep_currency(erp_fx_currency_options(), $existing)`: the enabled currencies, plus the expense's stored code marked "not enabled for the ERP", selected.
- A save in that code is refused by `erp_expense_save_check()` with "That currency is not enabled for the ERP." on `currency`, until another currency is picked on purpose. A new expense adds nothing to the list.
- The helper lives in `includes/erp/invoice_form.php` (the invoice, quote and purchase order editors use it the same way, `erp-manual-invoice-issue-checks.md`); the expense form loads that file.

## What went wrong before?
- The box offered only the enabled currencies, so an unpaid 100 EUR expense opened after EUR was taken off the list showed the first option, the home currency. A plain save (only a new description) wrote 100 of the home currency at rate 1, with no message; its base figures, and the reports built on them, changed with it. Seen on a sandbox before the fix.

## What about foreign currencies switched off?
- The box is not drawn then; that case is the save's own: `erp-expense-currency-kept.md` (PR #15532).

Related: docs/memory/erp/erp-expenses.md
