---
name: bug-hunt-areas-erp-expense-categories
description: The bug hunt of the ERP Expense Categories screen (2026-12-06, PR #14045): name clash and blank names fixed, what read clean, the repeat left for a decision
---

## Which area was hunted?
- Expense Categories (`erp_expense_categories.php`), `erp_expense_categories_save()` and its helpers in `includes/erp/expenses.php`, and the API's read-only `/erp/expense-categories` list.

## What did the hunt's PR fix?
- A name another category already had was saved. Add Expense's category list is keyed by its label, so the second "Rent" hid the first, and the reports showed two lines of one name. `erp_expense_categories_name_clash()` now refuses it ("Another category already has this name.") on the rows read `FOR UPDATE` inside the save's transaction, case and spacing ignored; the refused row (or the new-name box, id -1) is marked.
- Two stored rows of one name left as they are do not block a save: only a rename or a new category onto a used name is refused, so a site with old duplicates keeps saving.
- A name of no-break spaces passed the blank check; names are stored through `erp_expense_category_name_clean()` (space runs to one, trimmed).
- An account code typed in the New row without a name was dropped behind "The categories were saved."; `erp_expense_categories_new_row_blank()` refuses it. Tests: `tests/erp_expense_categories_test.php`.

## What was read clean?
- Access: `validate_erp_access($user)` at the door refuses a read-only accountant's POST, and the screen refuses them on arrival; a guessed id the list does not know is skipped by the save.
- No category is ever deleted (switched off only), so no expense or repeat points at a missing row; totals and the report group by `category_id`, so a rename moves every expense with it.
- CSRF token checked before the save; names and codes printed with `h()` here, on Expenses, Add Expense and the bank statement.

## What was left?
- Switching a category off stops its active repeats: the run saves through `erp_expense_save_check()`, which refuses a switched-off category for a new expense, so the repeat stores "Choose a category." and writes nothing more. Whether a repeat keeps its category or the screen warns first is a behaviour choice for the architect; the `bug` issue could not be opened from the hunt's session.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-expenses.md
