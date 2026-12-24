---
name: erp-list-invoice-date-range
description: ERP > Invoices read for a date range: Start and End by the issue date, how the days are read, what follows them (count, e-Document badges, Excel file, bulk action), where the range is kept
---

## How is the invoice list read for a month or a past year?
- ERP > Invoices: Start and End in a row under the toolbar, by the issue date, then Show; "All dates" drops the days and keeps the rest of the view. The list, "how many match", the e-Document counts (`erp_edoc_filter_counts($conditions)`) and "Export this view to Excel" follow the range.
- The row is not in the toolbar: on a phone the toolbar's tools scroll sideways, and both fields have to be in sight at 390 px.
- Tools > Export (`erp_export.php`) opens its own screen with its own days; it does not take the range.
- Before, the list held the latest 500 documents only: an invoice of an earlier year could be reached by the search alone (issue #19478).

## How are the two days read?
- By the reader of the ERP reports, `erp_profit_period()`, a day at a time: `erp_invoice_list_period()` in `includes/erp/invoice_search.php`. A pair is cut at two years there, for reports that read every line; a list has no such limit.
- An empty day leaves that side open. Two days the wrong way round are swapped. A day that does not exist shows "Please enter a valid date." and is not used; the other day still is.

## Where is the range kept?
- In the address (`from`, `to`), so sorting, searching, the due-date and e-Document views, a bulk action and the way back from an invoice keep it. Never in the session: the list opened from the menu another day is whole.
- While it is on, the line over the list names the days, beside "Clear the filter".

Test: `tests/erp_invoice_list_period_test.php`.

Related: docs/memory/erp/erp-invoice-register-cap.md, docs/memory/ui/pg-datepicker.md
