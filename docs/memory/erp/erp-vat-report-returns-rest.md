---
name: erp-vat-report-returns-rest
description: A foreign invoice given back in parts cancels out in the ERP VAT report and the accountant pack at each tax rate: which return takes the rounding rest, when none does, how far a filed period moves
---

## Which return takes the rest?
- The one after which nothing is left of the invoice in its own currency, the returns read in the order they were written (id). Its net, tax, second tax and withholding are the invoice's in the base currency less what the earlier returns took: `erp_vat_return_rest()` in `includes/erp/vat_report.php`, sales and purchases alike. The return's total does the same when it is written (`erp_return_grand_total_base()`, [[erp-return-quantities-and-currency]]).
- Before, each return was converted on its own: an EUR invoice at 1.10 given back in two parts left $0.01 of deductible VAT (#18860).
- A rate an earlier return gave back whole has its rest on the completing return too: its By rate row then holds a cent of a document with no line at that rate. The alternative, moving the earlier return, would change a period already filed when a later return is written.

## Where is it added?
- `erp_accountant_documents()` puts it on the document as `return_rest` (`erp_vat_with_return_rests()` reads the invoice and its other returns, which may lie outside the period). `erp_accountant_document_figures()` and `erp_vat_add_document()` add it, so the VAT report, its API answer, the accountant's screen and the pack agree. A reader that selects its own rows from `erp_invoices` does not have it.
- Nothing is stored: the figures are worked out at each run.

## When is there none?
- The invoice is in the base currency, a piece is still out, or a return's rate or currency is not the invoice's (that difference is not rounding).
- A cancelled return counts for nothing. Cancelling an earlier return takes the rest off the one that had completed the invoice; the next completing one takes it.

## How far does a filed period move?
- Only the completing return's figures, by the rounding rest: at most half a minor unit for each document (the invoice and its returns), so one minor unit for an invoice given back in two parts and two for three to four parts; By rate also half a unit for each line of those documents.

## What is not covered?
- Profit and loss (`erp_profit_report()`) converts line by line on its own, so its sales less returns can keep a minor unit or two of such an invoice.

Test: `tests/erp_vat_return_rest_test.php`.
