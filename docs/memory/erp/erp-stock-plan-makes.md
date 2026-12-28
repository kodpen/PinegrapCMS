---
name: erp-stock-plan-makes
description: The goods used in a make count in Stock Planning as units gone that day (speed, season, order-by day, dead stock); goods made, undone makes and old dates; what last_sale_date then means
---

## How do the goods used in a make count? (#20547)
- As units gone on the make's date: the `out` rows of `erp_make_items` whose make is not undone (`erp_stock_plan_makes_sql()`), the third source of `erp_stock_plan_units()` beside orders and sales invoices (`erp-stock-days.md`).
- So flour or green coffee has a speed, a season, an order-by day and a quantity to order. Before, a product that was only ever used stood as "dead stock" after 90 days and never got a speed.
- A product both sold and used counts both: the day's sum is rounded once.

## What does not count?
- What came out of a make: it is in the stock already and counts when it sells.
- An undone make, as a cancelled invoice.
- A make entered or undone for a day before the 14 the night counts again: the record stays as it was, the same as with an invoice.

## Where are they kept?
- In `erp_stock_days.sold` and `erp_stock_plan.last_sale` with the sales, without a column of their own. "Units a day" and `last_sale_date` of `GET /erp/stock-plan` therefore speak of sales and makes together.
- A site whose tables of a make are not there yet is read as before (`erp_make_ready()`).

Tests: `tests/erp_stock_plan_makes_test.php`. Related: docs/memory/erp/erp-stock-days.md, docs/memory/erp/erp-stock-plan-dead-stock.md, docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-make-ledger.md
