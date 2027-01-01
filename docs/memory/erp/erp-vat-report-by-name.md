---
name: erp-vat-report-by-name
description: ERP VAT report by tax name (GST + QST, CGST + SGST): the second table under By rate, where its figures come from, the line for taxes without a name, its workbook sheet and API field
---

## Where does the ERP VAT report show each tax by its name?
- In the card "By tax name" under Summary and By rate: name, rate, taxable amount, tax, in the base currency, sales invoices less sales returns, and the total tax. Sales only: a purchase keeps no names.
- `erp_vat_report()['names']` holds the rows (`includes/erp/vat_report_names.php`, loaded by that function). The Excel workbook has them as a last sheet "By tax name", so a script that reads a sheet or a column by its place finds the older ones where they were. API and MCP: `tax_names` (`name` and `rate` null for tax without a name).
- No names in the period: no card, no sheet, an empty list. A site whose invoices keep no names pays one query a month of the period.

## Where do the figures come from?
- The names each invoice keeps (`erp_document_tax_parts()`, [[erp-named-tax-parts]]), never today's zones. A line's tax is the figure By rate adds up (`erp_vat_line_bases()`, second tax included), shared among its names, so the total is calculated plus the second tax on sales, to the cent.
- "Taxes without a name": an older document, a typed line whose rate was changed by hand or that has a second tax (`erp-named-tax-parts-typed.md`), a line of a zone without names, and a line whose parts miss its tax. One row without a rate; left out when it comes to nothing.
- The taxable amount is that of lines that carried tax. A line at 0% and one paid on the customer's behalf ([[erp-on-behalf-mark]]) stand in By rate alone. An amount taxed under two names is in both rows, so the total row gives the tax alone.
- The return that completes a foreign invoice takes the rounding rest under each name too (`erp_vat_names_with_rest()`, [[erp-vat-report-returns-rest]]): an invoice given back whole leaves nothing under any name.

## What does it cost?
- A year of 50,000 invoices and 7,500 returns, nine in ten with names: 2.2 s before, 3.4 s after (182 queries, 314 after); a month 0.17 s and 0.26 s. The same year on a site without names: no change (sandbox, 2026-12-26).

## What does not follow it?
- The accountant's pack (its VAT sheet stays by rate), the One-Stop Shop Report, and the shop's own Tax Report, which reads orders, not invoices.

Test: `tests/erp_vat_report_names_test.php`.
