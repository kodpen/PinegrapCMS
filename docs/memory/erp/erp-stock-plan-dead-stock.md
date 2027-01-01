---
name: erp-stock-plan-dead-stock
description: When Stock Planning calls a product dead stock (erp_stock_plan_dead()): only days in stock count, from the last sale or the first night in the record; the first-night row; limits (#12713, PR #12757)
---

## When is a product dead stock?
- In stock and more than the dead-stock days (90 by default) in stock with no sale and no use in a make (`erp-stock-plan-makes.md`). Value = stock × the exact average cost (`erp-fine-stock-cost.md`), rounded once; null without a cost. The units a supplier feed writes are never dead stock; the shop's own at other locations can be (`erp-stock-supplier-own-units.md`).
- Days counted = calendar days from the start to today minus the product's `erp_stock_days` rows at stock 0 from the start on (`erp_stock_plan_dead_records()`, one grouped read per 500 products in stock).
- Start: the last sale or use in a make (`erp_stock_plan.last_sale`). Never sold: its first day in `erp_stock_days` when that is after the record began (`erp_stock_plan_began` mark), else `erp_stock_plan_history_from()`; never before the day the product was added (`products.created_timestamp`, 0 = not known), read by `erp_stock_plan_dead_records()` (#20276).
- Worked out when read (screen, `GET /erp/stock-plan` `dead` / `dead_value`); no column, no schema change, the dead-stock days setting unchanged.
- Architect (2026-12-01): only days in stock count; a new product or one back in stock starts from that night, not from the 420-day record's start; a restock does not reset the count (refused: a slow seller topped up now and then would never be dead, and a stock typed on the product form leaves no stock move). Issue #12713.

## How does the record know a product's first night?
- The night pass (`erp_stock_plan_record_day($day, true)`) writes a row (sold 0, stock read now) for each tracked product that has no `erp_stock_plan` row yet: new, or just set to track stock. Only once the plan has been built (`erp_stock_plan_planned` mark), or every product would look new.
- A row with no sale and stock above 0 has no other source, so the 14-day recount keeps it (`erp_stock_plan_recount()`); a sale row whose sale was cancelled still goes.
- Why (#12713): a product added a week ago with 50 units, or one sold out for 100 days and restocked yesterday, read as dead stock at once.

## What are the limits?
- Days before the record began count as in stock (its stock then is not known).
- A product whose day added is not known (older than `products.created_timestamp`) and that has no first-night row counts from the record's first day until it sells. Before #20276 every product held the night the record began did, so a shop that had just switched Accounting on read a piece added that day as dead stock.
- A night the job did not run has no row: counted as in stock.
- A never-sold product held when the record began and set to 0 by hand later counts from that first 0 night (fewer days, not more).

Tests: `tests/erp_stock_plan_forecast_test.php`, `tests/erp_stock_plan_test.php`.

Related: docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-stock-days.md
