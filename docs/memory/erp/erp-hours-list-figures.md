---
name: erp-hours-list-figures
description: How the "List of hours" of an ERP invoice agrees with the invoice to the cent: line totals shared among the hours, the rows Difference and Discount, the exact rate, and what is refused
---

## How does it agree with the invoice to the cent?
- `erp_hours_list_rows()` never works an amount out anew: a line's stored `line_total` is shared among its entries with `erp_allocate()`, in the currency's own step. A row can be a cent off its hours times rate, as the line is (twenty minutes and four hours at 240.00 are 1,039.99).
- Hours cut or added on the line stand as a row "Difference", a line's discount as "Discount"; then the other lines, each tax by its own name, withholding and the invoice's total.
- `tax_total` holds both taxes, so "Calculated VAT" is `tax_total - tax2_total` and the second tax (Settings › its own name) has the next row. Before #23168 the VAT row held both: the list said another VAT than the invoice it goes with (`erp-tax-names-zones-and-second-tax.md`). A list kept with an invoice stays as made; "Replace the list" on the invoice makes it anew.
- Refused in words: no line names a task; hours whose tie was undone; rates asked for while a line's unit is no longer the hour. Time whose line was taken off is not listed.
- The rate column is the line's exact price (`erp_price_exact()`, `erp-fine-unit-price-model.md`), so 1.0045 is printed as it is.

Related: `erp-hours-list.md`. Tests: `tests/erp_hours_list_test.php`.
