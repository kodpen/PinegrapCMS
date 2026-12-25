---
name: erp-profit-donation-cost
description: ERP Profit and loss: a donation line's cost is 0 and known, so it has no "no cost known" mark and is not in uncosted_lines; which product type is asked, and what a changed or deleted product does
---

## Does a donation count as a line without a known cost?
- No. A gift of money has no goods behind it: its cost is 0 and known. `erp_profit_costless_kind()` (`includes/erp/profit_costless.php`) names a product whose `products.selection_type` is `donation`, and the report costs it at 0. Services follow the same rule: `erp-profit-service-without-cost.md`.
- Before (#19221) each gift was marked "no cost known" and the note called its profit overstated: a charity's treasurer was sent to Stock and cost for something nobody can put right there.

## Which readers follow?
- All that show the mark read it from `erp_profit_report()`: the screen's note and By product row, the workbook (`?export=xlsx`), the API's `uncosted_lines`. The dashboard's month card shows only the totals, which do not change, and the accountant's pack does not carry the figure.

## What if a cost is known for a donation?
- It is kept: a line with a costed stock move, or a product with an average cost, is costed as any other and shown as estimated where it is.

## What if the product was changed or deleted after the sale?
- Neither `erp_invoice_items` nor `order_items` keeps the selection type, so the product as it is today is asked. Goods without a cost turned into a donation lose the mark; a donation turned into goods gets it.
- A deleted product tells nothing: its lines keep the mark, as goods of unknown cost.

Related: docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-profit-report-rows.md
