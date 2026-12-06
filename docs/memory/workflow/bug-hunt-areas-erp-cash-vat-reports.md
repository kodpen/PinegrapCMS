---
name: bug-hunt-areas-erp-cash-vat-reports
description: Bug hunt of the ERP money reports (2026-12-04): cash forecast, cash flow, VAT report, account reconciliation; what was fixed, what read clean, what was left
---

## Which area and files?
- `includes/erp/cash_forecast.php`, `includes/erp/cashflow.php`, `erp_cashflow.php` (both views), `includes/erp/vat_report.php`, `erp_vat_report.php`, `includes/erp/reconciliation.php`, `erp_reconciliation.php`, `get_erp_reconciliation_pdf.php`.
- Hunted in the PR `[iş] Bug hunt — erp-cash-vat-reports`; tests `tests/erp_cash_vat_reports_test.php`.

## What was fixed?
- Cash flow: the period's length was seconds / 86400, a day short across a daylight saving change (a 31-day March read "30 days" in Berlin, the 1100-day cap cut a day early). Now calendar days (`date_diff`).
- Cash flow, By till: a passive till with no movement in the period was hidden even while it held money; its opening was still in the period's opening, so the tills' closings no longer added up to the closing. It is hidden now only when it holds nothing (`erp_cashflow_till_listed()`).
- VAT report: By rate converted each line of a foreign-currency document on its own, so its tax drifted from the Summary and the documents table by up to half a kurus a line. The lines now take the document's rounded figure, the difference on the last line (`erp_vat_line_bases()`); the accountant pack's VAT sheet uses the same helper.

## What read clean?
- Forecast: past due counted as today, horizon columns, cheque tills left out of today's cash and cheques counted on their due dates (a given cheque's till goes below zero at writing, the bank's payment is a transfer), returns taken off open invoices, unpriced repeating documents, the cash right on screen and API.
- Cash flow: transfers out of the all-tills view, ISO week keys at the year end, empty slices, CSV against the screen, the till filter.
- VAT report: cancelled documents and drafts out of totals, returns subtracted, withholding apart, months of an empty period, the two-year cap, the export against the screen.
- Reconciliation: as-of balance from the ledger, the folded opening, reply date, the read-only accountant's send card.
- All four screens at 1440 and 390 px: no page overflow, no PHP notice, no script error.

## What was left?
- Nothing opened as an issue.
