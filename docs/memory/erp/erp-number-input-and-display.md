---
name: erp-number-input-and-display
description: How the ERP reads typed quantities, amounts and rates and writes figures back: decimal comma by store country, separators by panel language, percent text, CSV delimiter, paper size.
---

## How is a typed quantity read?
- `erp_quantity_in()` (`includes/erp/money.php`): both separators are accepted; with both, the last one is the decimal one; a separator that appears twice groups; a single point is a decimal point (what the ERP writes back into its own fields).
- The one ambiguous case, a single comma with three digits behind it (`1,500`: one and a half in Istanbul, fifteen hundred in Chicago), is settled by the store's country: `erp_decimal_comma()` (a list of decimal-point countries; every other country writes a decimal comma). Behind a zero or four digits (`0,385`, `1234,385`) the comma is a decimal everywhere: 0,385 kg was sold as 385 kg.
- Never `str_replace(',', '.')` and never `erp_fx_rate_in()` for a quantity: the rate reader always takes the last separator as the decimal one.
- The return screen (`add_erp_return.php`) reads each line's quantity with it; a figure with a minus sign is 0, so the line is not returned (before, `str_replace` read `1.250,5` as 1.25; #3643).
- The scripts follow the same rule through `data-decimal-comma` on the form: `erp_invoice_editor.js` for the invoice and waybill editors (`invoice_form.php`, `waybill_form.php`), the expense form's own script (`add_erp_expense.php`).
- Amounts are read by `erp_kurus()` (the last separator with at most two digits behind it is the decimal one), rates by `erp_fx_rate_in()`.

## How are figures written on screens and documents?
- Separators follow the panel language, not the store's country: `erp_number_separators()` → `pg_number_separators()`, read from the language file (tr 1.234,56 · en 1,234.56 · fr 1 234,56 with a no-break space).
- `erp_decimal_text()` puts the thousands mark between whole groups: reversing the joined string broke a no-break space, and an incoming e-invoice price of 1000+ printed empty in French.
- Amount `erp_money_out_currency($kurus, $code)` (`erp_money_out()` for the home currency), rate `erp_fx_rate_text()`, quantity `erp_quantity_text()`, percentage `erp_percent_text()` (Turkish `%20`, other languages `20%`, up to three decimals).
- Never `number_format(..., '.', ',')` for an amount and never `'%' . $rate`: both print one language's shape in every language.
- A count (movements, documents, badges) is `pg_format_number($n, 0)`, never `number_format($n)`: its comma reads as a decimal in Turkish.
- `erp_invoice_editor.js` writes a rate with `percentText()`: the `{var:1}%` template (`data-text-percent`) and the display decimal mark (`data-decimal-mark`, from `erp_number_separators()`) on `invoice_form.php`. `data-decimal-comma` is the input rule, not the display mark (#2874, pinned by `tests/erp_panel_language_test.php`).

## What stays in machine format?
- A value put into a form field: an amount as two decimals with a point (`number_format($kurus / 100, 2, '.', '')`), a rate as `erp_fx_rate_out()` (point, at least four decimals). The readers above take both back.
- Files and the API keep their own fixed formats.

## What else follows the store's country?
- CSV delimiter `erp_csv_delimiter()`: `;` where the decimal comma is used, `,` elsewhere; the importers detect either. Every ERP CSV uses it, the audit trail download included.
- PDF paper `erp_paper_size()` (`includes/erp/document.php`): `letter` for the US, Canada, Mexico and a few other American countries, `A4` elsewhere. The built-in templates write `@page { size: {{paper}} portrait; … }`.

## How does the counter sale screen write money?
- With the ERP on, `local_sale_money()` (`includes/local_sale.php`) writes through `erp_money_out()`, so the till and the invoice it produces read alike; with the ERP off, `prepare_amount()`.
- The screen's script formats the change and the quick amounts itself, with the separators `local_sale_number_separators()` puts into the `pg_sale_config` JSON (`decimal`, `thousands`) of `add_order.php`.

Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/ui/money-field-input-mask.md
