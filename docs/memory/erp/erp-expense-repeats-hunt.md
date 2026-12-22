---
name: erp-expense-repeats-hunt
description: Bug hunt of repeating expenses and the purchase order API (2026-12-22, PR #17698): a run that died lost a month, wiped lock notices, unclear reasons, dry runs, 409s; what read clean, what was left
---

## Which area was hunted?
- `includes/erp/expense_recurring.php`, `erp_expense_recurring_job.php`, the repeat parts of `add_erp_expense.php`, `edit_erp_expense.php`, `erp_expenses.php`, and `includes/erp/api_purchase_orders.php`.
- Tests: `tests/erp_expense_repeats_hunt_test.php` (the run over a database in memory), `tests/erp_api_purchase_orders_hunt_test.php`.

## What was fixed in repeating expenses?
- The date was moved on in a statement of its own before the expense was written: a run that ended between the two (time limit, a failed query ends the request) lost that month for good and stopped a repeat on its last date. Both are one transaction now. The row is read again under the lock, so an amount corrected while the run was under way is the one written.
- A month skipped in the locked period was said in `last_error` and wiped by the next month written in the same run. The skipped dates stay named until a later run writes one.
- `erp_expense_recurring_description()` took any bracket ending in four digits for a month: "Phone line (0532 111 2233)" lost its number. Only a month's name with its year is replaced; past 255 characters the words are cut, not the month.
- A repeat whose category is switched off said "Choose a category.", one without a recorded rate "Enter an exchange rate greater than zero.": the reason now names the category, or the currency and the day, and what puts it right.
- A repeat with neither supplier nor description was a blank row on the Expenses list, its link not pressable: `erp_expense_recurring_label()` falls back to the category.

## What was fixed in the purchase order API?
- The dry run answered 200 where the call is refused: a customer-only account (create, update), and the invoice of an order whose currency was taken off the list or whose total does not convert.
- A change or an invoice that lost a race answered 422; now the documented 409 (`purchase_order_not_editable`, `purchase_order_not_invoiceable`).
- An unknown `lines[].key` on an update was kept as a new line's key; now 422 on that field.

## What read clean?
- Month ends, 29 February, the clock change (dates are stepped as calendar days), the end date, the first date and the restart, one lock per family, the 12-date and 50-row caps, the read-only accountant, the till right on a paid repeat and on its till change.
- A foreign expense takes the rate recorded for its own day, or the last before it; the tax is worked out again from the kept rate.
- Purchase orders: paging, `late`, the status moves and their events (each guarded, announced once), quantities over what was ordered, the e-mail.

## What was left?
- The repeating invoice run still commits its claim before it writes: issue #17704.
- A date that waited (a till taken off) is passed over when the repeat is stopped and started again; the card says from which date it goes on.
- Two order lines sent with one key: the first keeps it, the second becomes a new line.

Related: docs/memory/erp/erp-recurring-documents.md, docs/memory/erp/erp-purchase-orders.md, docs/memory/erp/erp-api-documents-hunt.md
