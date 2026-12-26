---
name: erp-vat-report
description: ERP VAT report: the one place tax totals are added up (vat_report.php), calculated, deductible and difference, what never counts, the figures and chart on top, the menu name.
---

## Where are tax totals added up?
- Only in `includes/erp/vat_report.php`: `erp_vat_add_document()` and `erp_vat_add_expense()` fill an `erp_vat_bucket()`, `erp_vat_sorted()` orders it (sales, sales returns, purchases, returns to suppliers, expenses; lower rate first; tax paid at import: erp-expense-tax-only). The screen (`erp_vat_report.php`, `erp_vat_report()`), its workbook (`erp_vat_workbook()`) and the accountant pack's VAT sheet all use them, so the three agree.
- Never add VAT up in another loop; a new tax source goes in here (and the pack: erp-accountant-pack.md).

## What are the figures?
- Calculated = sales − sales returns. Deductible = purchases − returns to suppliers + the VAT of expenses whose VAT is taken back (`tax_deductible = 1`); the VAT of the rest is a cost. Out too: a purchase line marked `on_behalf`.
- Difference: `erp_vat_difference($calculated, $deductible, $withheld_sales)` (`includes/erp/rules.php`); the VAT withheld on sales comes off only while `erp_vat_net_withholding()` is on (erp-accounting-rules.md). Caption: `erp_vat_difference_label()`. Never subtract it by hand.
- The second tax is reported apart and never enters the difference: a line's VAT is `tax_total − tax2_amount`.
- Base currency throughout. Foreign lines convert via `erp_vat_line_bases()` (rounding gap on the last line), so By rate adds up to the Summary; returns: erp-vat-report-returns-rest.md. Drafts count for nothing; a cancelled document or expense is listed and marked, never in a total.
- Expenses come from `erp_expenses_period($from, $to)` (`includes/erp/expenses.php`): every expense of the period, oldest first, no cap; the accountant pack reads the same. Never `erp_expenses_list()`: it serves the list screen, stops at 5000 rows newest first, and a period with more lost its oldest. Test: `tests/erp_vat_report_expense_cap_test.php`.
- Also shown: the period's completed orders without an invoice and their tax (`erp_vat_uninvoiced_orders()`): a sale the report cannot see.

## What does the screen draw over its tables?
- The report screens' shared view (`ui/report-view.md`, #8827) where the four figure cards stood: `pg_report_view_vat_figures()` gives Calculated, Deductible, Difference and, with withholding, Withholding, each with the card's note; a negative difference's note is marked `bad`. Money is `erp_money_out()` text, from the same `erp_vat_report()` totals.
- The chart, `pg_report_view_vat_chart()`: over two months or more a line of the calculated tax by month with the deductible tax (purchases + expenses) dashed beside it, read from the By month figures; a month below zero is drawn at zero (the line starts at zero), its tip says the real figures.
- The line's title names both lines: "VAT by month" (`'{var:1} by month'` with `$names['tax']`, the site's tax name).
- Over one month "Tax by document type": the tax of sales, sales returns, purchases, returns to suppliers and the expenses' deductible tax, those above zero, drawn only with two kinds or more (RS8c).
- The note about orders without an invoice is `div.alert.theme-warning.pg-report-note`, body text size. The documents card's head counts its rows (`#erp_vat_count`, "25 of 59 documents shown"), lists the first 25 of the chosen kind and "Show all" lists the rest (no inner scroll box); a sort counts again. On a phone the Document type label stays with its select (`span.pg-report-field`).
- The report has no saved settings, so no settings drawer and no ready report. Their look (frames, report tables): `ui/look-report-screens.md` (#8981).

## What is the report called?
- In the menu `pg_erp_tax_report_label()` (`includes/fn/ecommerce.php`): the menu is built before the ERP loads. Inside the ERP `erp_tax_label('report')`. "VAT report", or "<name> report" when `config.erp_tax_name` is set.
- Screen gate: `validate_erp_access($user)` (any ERP user).
