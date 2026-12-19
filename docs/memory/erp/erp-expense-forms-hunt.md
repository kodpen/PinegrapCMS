---
name: erp-expense-forms-hunt
description: Bug hunt of the ERP expense forms and categories (2026-12-19): the exchange rate box refuses what is not a number; what read clean, what was left
---

## Which area was it?
- `add_erp_expense.php`, `edit_erp_expense.php`, `erp_expense_categories.php` and what they call in `includes/erp/expenses.php`. The Expenses list (erp-money-screens-hunt.md) and repeating expenses (erp-recurring-returns-hunt.md, erp-expense-recurring-restart.md) were hunted before and not read again.

## What was fixed?
- The Exchange Rate box of New expense and Change the expense (foreign currencies on, a currency other than the home one) was read with `erp_fx_rate_in()`, which keeps only digits and separators: `1e3` was saved as a rate of 13, `-35` as 35, and a word as no rate, so the recorded rate was taken in place of what was typed, with no word.
- The form now asks `erp_typed_number_ok()` (`includes/erp/money.php`) first and refuses with "Enter the exchange rate as a number." on the rate box, as it already did for the amount, the tax rate and the tax amount (erp-expense-form-checks.md).
- Test: `tests/erp_expense_form_test.php` (`test_erp_expense_form_refuses_a_rate_that_is_not_a_number`).
- The invoice, quote and purchase order editors and `add_erp_receipt.php` read their rate box the same way and were not changed by this hunt.

## What read clean?
- Money: integer minor units throughout; `erp_expense_figures()` splits the VAT with `erp_split_gross()` / `erp_apply_rate()`, a typed VAT amount only within the rounding slack; the base total and base VAT are converted once each and the net is the difference; no `(int)` cut of a computed amount.
- Dates: expense and payment date not after today, payment not before the expense, the lock asked for the stored date, the new date, the payment date and, on cancel, the payment's movement date.
- Paid and cancelled expenses: a paid one keeps figures, date and currency (only category, supplier, receipt number, words and "Tax taken back" change); a cancelled one is refused; the change re-reads the status `FOR UPDATE`; a paid cancel needs the till right on the locked row.
- Till choice: `erp_expense_till_refusal()` (active, the expense's currency while foreign currencies are on) for Paid now, Pay and the repeat.
- Categories: blank names, name clashes (case, spacing, Turkish İ/I), the new row with a code and no name, one transaction for the whole list, switched off instead of deleted, a switched-off category kept on the expenses that hold it.
- Rights and forms: the read-only accountant is refused on arrival and on every POST; tokens on every form; single-value fields; stored names and labels escaped with `h()` (liveform prints select labels as given, the screens escape them).
- Receipts: type read from the bytes, the size checked before reading, a replace refused for a cancelled expense or one in a locked period.

## What was left?
- A first receipt can still be kept on a cancelled expense by a hand-made POST or `POST /erp/expenses/{id}/receipt`; the view offers no attach form for one. Only a replace is refused.
- A due date before the expense date is taken; the view shows the expense as Overdue at once.
- A category's Sort Order past the database column's range answers with the database's own error text.

Related: docs/memory/erp/erp-expense-form-checks.md, docs/memory/erp/erp-expenses.md, docs/memory/workflow/bug-hunt.md
