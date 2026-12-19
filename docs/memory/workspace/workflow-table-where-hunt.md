---
name: workflow-table-where-hunt
description: Bug hunt of wtable_where.php (conditions, sort, totals over workflow table rows): the text sort fix, what read clean, what was left open
---

## What was read?
- `includes/workspace/wtable_where.php` whole, with its callers' value paths: `wtable_query.php` (refusal words, `ws_wtable_query_screen_value()`), `flow_rows_get.php`, `flow_conditions.php` (task field values as text), `wtable_rows.php` (formula values), the cell checks in `wtables.php`.

## What was fixed?
- Sorting a text column put "Alican" before "Ali Veli" and "Ali Zeki": `strnatcmp()` skips whitespace, so the names compared as "aliveli" and "alican". `ws_wtable_sort_key()` now turns a run of spaces into one `\x02`, below any letter or figure; figures still sort by size. Test `test_workspace_wtable_where_sorted_spaces`.

## What read clean?
- Number, money and formula by size: 10.50 > 10 holds, 9 > 10 does not, 0 is no empty cell, negatives compare; a numeric text cell is read as its number.
- Money from the table screen: 12,50, 12.50, 1.234,56 and -0,5 become minor units with `round()`; from the API a decimal is refused as not_minor_units.
- Formulas are always a number or null (an error); a formula over money works in whole units (`ws_wtable_formula_operand()`).
- Dates at the coarser of the two; a status by key (a rename keeps the key); a checkbox missing cell is 0; text folds İ/I/ı/i ("İstanbul" contains "i").
- Empty cells: sizes never hold, "is not" holds, "is empty" holds; zero conditions keep every row for all and any; a condition on a deleted column holds for no row.
- Sort: empty cells last both ways, rows alike in table order, numbers as text by size. Totals: empty cells left out of the average, no rows gives sum 0 and no average, money's average `round()`ed; 5000 rows of at most 1e15 cannot overflow an int.
- Refusal words name the condition by its place ("Condition 2: …") and the column where the fault is the column's.

## What is left open?
- Text conditions fold case and the Turkish i letters but not marks: "Name contains seker" misses "Şeker", "cafe" misses "Café", while the sort and the workspace search (utf8mb4_unicode_ci) ignore them. Changing it changes what "is" matches: a product question, not changed here.
- A text column offers no "does not contain"; a list column does.
- A money value of more than 15 figures is refused as "not a whole number" though it is one; the cell could not hold it anyway.
