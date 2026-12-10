---
name: bug-hunt-areas-erp-money-screens
description: The bug hunt of the ERP Expenses, Bank statements, Purchase orders and Quotes list screens (2026-12-10): three silent list limits fixed, what was read clean and what was left
---

## Which area was it?
- The list screens `erp_expenses.php`, `erp_bank_statements.php`, `erp_purchase_orders.php`, `erp_quotes.php`: filters, paging, the Take in form, rights, CSRF, amounts and dates. The modules behind them were read, not changed; `includes/erp/list_export.php` was held by another hunt.

## What did the hunt fix?
- Bank statements: the list stops at the latest 200 (`erp_bank_statements_list()`) and the Summary card summed the drawn rows, so the lines still to do of older statements were missing from To do. The Summary now counts every statement and its lines with its own queries; a full list says "The latest 200 statements are shown."
- Expenses: the list drew the newest 1000 expenses of the period with no word, while the figure cards and By category count every expense. The screen asks for 1001 and, when cut, says so under the list. The Excel file still stops at 5000 rows.
- Purchase orders and Quotes: the note above one account's list ("Showing: …") printed the drawn row count, which stops at 300, as that account's total. It now reads "300+" when the list is full.

## What was read clean?
- Every filter takes one value (an array counts as not given), status and state keys are checked against the module's lists, search is cut to 100 characters and escaped with `addcslashes()` for LIKE.
- Rights: Bank statements asks the cash right, the others the ERP right; New buttons and the Take in form are hidden for the read-only accountant, whose POST the gate refuses. Take in checks the token, an oversize body, the till (active, bank kind) and the file.
- Money is shown from integer minor units (`erp_money_out()`, `erp_money_out_currency()`); the Excel money columns divide by 100 in `erp_accountant_cell()`.
- The period picker: a month or year outside the offered list is added so Filter keeps it; two dates are capped at two years with a warning.

## What was left?
- A year outside 1970–2100 in the address (`period=year-1900`) shows this month's expenses while the picker reads that year, with no warning; nobody reaches it from a screen.
- The expenses Excel file stops at 5000 rows with no word in the file.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-erp-expenses.md, docs/memory/workflow/bug-hunt-areas-erp-quotes-purchase-orders.md, docs/memory/workflow/bug-hunt-areas-erp-bank-statement-lines.md
