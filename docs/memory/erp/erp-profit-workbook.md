---
name: erp-profit-workbook
description: The first sheet of the Profit and loss workbook says every row of the screen's statement, in its order and words; what only one of the two has, and what other exports carry
---

## What does the workbook's first sheet hold?
- Every row the statement of `erp_profit.php` draws, in its order, with its words and figures, and none that the screen leaves out: `erp_profit_summary_rows()` (`includes/erp/profit.php`). A row added to the screen's statement is added there too.
- Only when they have something, as on the screen: Completed orders without an invoice (when they are counted), Gift cards sold, the estimated part of the cost, Goods lost with its parts, Small remainders given up, Exchange difference, Cash rounding.
- The rows drawn small on the screen (Gift cards sold, the parts of the goods lost, the expense categories) start with four spaces: they open the row above and are not added to the sum.
- The estimated part of the cost is a note under Cost of goods sold on the screen and a row of its own here, at the same place.
- The margins the screen prints beside Gross profit and Net profit are the third column.
- Symptom it fixed (#19897): a shop that sold gift cards read "Gift cards sold, not in net sales" on the screen and nothing in the workbook, so the difference from the Order Report had no reason there. The workbook also wrote rows of 0.00 the screen leaves out, and the parts of the goods lost after Net profit.

## What has only one of the two?
- The workbook: the period's two dates, and at the end the lines of products with no cost known; the screen says both outside the statement.
- The screen: the explanations under the rows and the notes above it.
- The By month sheet always has its Goods lost column; the screen's table only when goods were lost.

## Where does the gift card figure come from?
- `pg_gift_card_sales_between()` for the report's own days, in the base currency, as on the screen. A refund does not lower it: `orders.refunded_amount` does not say what it was for (`erp-profit-gift-card.md`).

## What do the other ways out say?
- Print is the screen itself. `GET /erp/reports/profit`, which the MCP tool reads too, gives named figures and not the statement; it has no gift card figure.
- The accountant pack has no profit and loss: its summary is of the documents and the VAT.

Tests: `tests/erp_profit_workbook_test.php`.

Related: docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-profit-gift-card.md, docs/memory/erp/erp-profit-goods-lost.md
