---
name: erp-expense-category-names
description: Expense Categories names: each is its own (case and spacing ignored), blank and nameless-code rows refused, old duplicates still save (#14045)
---

## May two expense categories share a name?
- No. Since #14045 `erp_expense_categories_save()` refuses a rename or a new category onto a name another category has ("Another category already has this name."), compared by `erp_expense_categories_name_clash()` without case and spacing, on the rows read `FOR UPDATE` in its transaction.
- Why: Add Expense keys its category list by the label, so a second "Rent" hid the first; the expense reports showed two lines of one name.
- Two stored rows of one name that the save leaves as they are do not block it, so a site with old duplicates keeps saving.

## Are names in Turkish capitals the same name?
- Yes. The compare reads İ, I, ı and i as one letter before lowering. Until the ERP bug hunt of 2026-12-16, `mb_strtolower()` turned "KİRA" into "ki̇ra" (i and a combining dot), so a new "KİRA" beside "Kira", or "ISITMA" beside "Isıtma", was saved as a second category.

## What counts as a blank name?
- `erp_expense_category_name_clean()` turns runs of spaces, tabs and no-break spaces into one space and trims; what is left empty is blank ("Every category needs a name.").
- A New row with an account code but no name is refused (`erp_expense_categories_new_row_blank()`), not dropped behind "The categories were saved."

## Which row does a refusal mark?
- The save returns `id`: the category's id, or -1 for the New row; the screen marks that name box `is-invalid` and keeps what was typed.

Related: docs/memory/erp/erp-expenses.md
