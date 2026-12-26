---
name: erp-expense-tax-only
description: An expense that is all tax, paid at customs (import VAT, GST): the switch on New Expense, net 0, what refuses it, its line in the tax report and workbook, tax_only in the API
---

## What is it for?
- A firm that buys abroad pays the import tax at customs on a paper that holds tax and no goods. New Expense has the switch "The whole amount is VAT (paid at customs)" (the store's tax name): net 0, tax = total, the rate still chosen, deductible by the category.
- Architect (2026-12-25): stored as it is, no column marks it. `erp_expense_tax_only()` reads it from the document's figures (net 0, tax not 0), never from the base ones: a small net can be 0 in the home currency.

## What refuses it?
- `erp_expense_figures(…, $tax_only)` is the only door to net 0 with tax. Without the switch a typed tax as large as the total is refused, also inside the rounding slack of a receipt of a few kurus.
- With it: a rate of 0 (exempt), and a tax amount other than the amount. "VAT included" is not read.
- A repeat: it cannot be started from one, an expense with an active repeat cannot be turned into one, and a change of one hands nothing to a repeat of its family (`erp_expense_recurrence_changes()`).

## What does the hint say it is not for?
- Customs duty (an ordinary expense or part of the goods' cost), and tax declared on the return instead of paid at the border (postponed accounting, reverse charge): it would be deducted without having been paid.
- A forwarder's bill that mixes this tax and services is two expenses, one with the switch and one without. Holding it as one is a wish.

## Where does it show?
- Tax report, By rate: a line "VAT paid at import" after the rate's own expenses, base 0 (`erp_vat_add_expense()` marks the row `import`; `erp_vat_tax_name()` names it). The same in the report's workbook and the accountant's VAT sheet; the document rows and the expenses sheet carry the customs paper's number and date.
- The Deductible VAT totals include it. API `/erp/reports/vat`: `rates[].at_import`.
- API and MCP: `tax_only` on create and update, read back on the expense; left out of an update it stays as it was. The webhook payload has no such field: net 0 with a tax says it.
- No list or sum divides by an expense's net (list, categories, dashboard, exports, Profit and loss add amounts up); a new one has to allow for net 0.

Tests: `tests/erp_expense_tax_only_test.php`.

Related: docs/memory/erp/erp-expenses.md, docs/memory/erp/erp-vat-report.md, docs/memory/erp/importer-quarter-hunt.md
