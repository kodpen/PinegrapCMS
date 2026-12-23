---
name: erp-profit-report-returns-rest
description: A foreign invoice given back in parts cancels out in ERP profit and loss, in the totals and on each By product row; its net is the VAT report's, line by line; where the rounding rest sits and why
---

## Does a foreign invoice given back in parts cancel out?
- Yes, in `erp_profit_report()` (`includes/erp/profit.php`): sales less returns, the costs from purchase invoices, By account and each By product row come to zero once the returns gave all of it back. Before, each line was converted on its own and a minor unit or two stayed.
- Which return takes the rest, and when none does (base currency, a piece still out, another rate, a cancelled return), is the VAT report's rule, `erp_vat_return_rest()`: [[erp-vat-report-returns-rest]]. Profit and loss has no rule of its own.

## Does its net agree with the VAT report's?
- Yes, document by document: the lines are converted with `erp_vat_line_bases()`, so they add up to the document's own net. Before, a foreign document of several lines could differ by half a minor unit a line, returned or not.

## On which row does the rest sit?
- In the month and the account of the completing return, and on the product whose pieces drifted (`erp_profit_return_rest()`), not on that return's last line: put there, the totals would close while one product kept a cent and another lost it.
- The split by product is needed for purchases too: only the lines without a product are a cost, so only their part of the rest belongs in "Costs from purchase invoices"; the rest of the goods lines is left out as the goods are.
- A product an earlier return gave back whole can so have a row of a cent and no quantity in the completing return's period, like the VAT report's By rate row.
- A product still open in the invoice's own currency gets none: that is not rounding.

## Who reads it?
- The screen, the workbook, the dashboard card and the API all read `erp_profit_report()`; nothing is stored. It costs at most four more reads for each 500 invoices given back, never one a line.

Tests: `tests/erp_profit_return_rest_test.php`. Related: [[erp-profit-report]], [[erp-profit-report-rows]].
