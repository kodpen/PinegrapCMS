---
name: erp-stock-plan-dead-stock
description: When Stock Planning calls a product dead stock (erp_stock_plan_dead()): the start day, why a new or restocked product reads dead, the open question (#12713)
---

## When is a product dead stock?
- `erp_stock_plan_dead()` (`includes/erp/stock_plan.php`): stock above 0 and more than the dead-stock days (calendar days, 90 by default) since `last_sale`, or since `erp_stock_plan_history_from()` when it never sold. Value = stock × `erp_product_costs.avg_cost`, rounded.
- Read when the screen, the bell or `GET /erp/stock-plan` reads the plan; no column holds it (`erp-stock-plan-forecast.md`).

## Why does a new or just restocked product read dead?
- Days at stock 0 count as unsold days, and `products` has no creation date: a never-sold product counts from the start of the 420-day fill.
- So a product added a week ago with stock, or one that sold out 100 days ago and came back yesterday, is dead stock at once (issue #12713, stock planning bug hunt #12709).

## Is the start day going to change?
- Open: the rule is the owner's (2026-11-20, poll 163) and a new start day changes it, so the choice waits on the architect; the question is in the PR that says `Fixes #12713`.

Tests: `tests/erp_stock_plan_forecast_test.php`.

Related: docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-stock-days.md, docs/memory/workflow/bug-hunt-areas-stock-planning.md
