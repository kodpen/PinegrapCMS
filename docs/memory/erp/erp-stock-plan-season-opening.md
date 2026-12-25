---
name: erp-stock-plan-season-opening
description: Stock Planning's season factor reads last year's two windows per day in stock: after a closed season, for a product that was missing for weeks, at a season's end; what the record knows of a year ago
---

## Which factor does the plan use just after a season opens? (issue #20704, PR #20812)
- 1 when the weeks ahead sell what the first weeks sold: `erp_stock_plan_season()` divides last year's units a day of the coming 56 days by those of the 56 days before, both per day in stock.
- Before, both were plain sums: from the middle of May to the middle of June a shop closed all winter read up to 2, so To order asked for up to twice what sells.

## Which days are left out?
- `erp_stock_plan_in_stock()`, for the speed and the season: a day with stock 0 goes with its units; a day with no row or with stock unknown counts as in stock.
- Earlier window: every day without stock. Coming window: only those after which the product came back in that window.
- The days after the coming window's last day in stock are counted, with what they sold: goods that did not come back were at the end of their season (`erp-stock-plan-season-end.md`).

## What does a product read that was missing for weeks and came back?
- 1 at an even pace, in one window or both. Before, two weeks out in the coming window read 0.75 and it was ordered short.

## When is a window too thin?
- Under 14 days to read (`ERP_STOCK_PLAN_MIN_DAYS`, the speed's floor) or under 10 units: 1. In the coming window the counted days after the last day in stock are among the 14, else the last two weeks of a season would read 1 and not 0.5.

## What does the record know of a year ago?
- Rows are kept 430 days and the season reads back 420.
- Days filled in from orders have no stock (NULL): in the record's first year the opening still reads as a rise, up to 2.

Tests: `tests/seasonal_shop_hunt_test.php`, `tests/erp_stock_plan_forecast_test.php`.

Related: docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-stock-plan-season-end.md
