---
name: erp-profitability-line-without-cost
description: Accounting › Profitability marks only the product without a known cost in an incomplete order, and gives a product without a cost no break-even price
---

## Which products of an incomplete order read "no product cost known"?
- Those whose line has no cost row of its own (`erp_profitability_split()`, #20422). A service or a donation without a cost is never marked (`erp-profit-service-without-cost.md`). When no goods line or every line has one, all goods are marked: which one lacks it is not known.
- Before, tomatoes with a purchase price were marked because the strawberries of the same order had none.
- The workbook's state, the API's `incomplete_orders` and the margin on Edit Product's Performance card read the same rows.

## What is its break-even price?
- None, a dash, while an order of the 90 days lacks the product's cost (`erp_profitability_break_evens()`), and for a service or donation without a cost. Before it read 0.00, as if any price were a gain.

Tests: `tests/produce_wholesaler_test.php`. Related: docs/memory/erp/erp-order-profit-profitability.md, docs/memory/erp/erp-order-profit-break-even-bell.md
