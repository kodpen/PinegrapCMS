---
name: erp-stock-plan-season-opening
description: Stock Planning in the first weeks of a season: the season factor reads last year's earlier weeks per day in stock, so closed months are no slow weeks; what the record knows of a year ago
---

## Which factor does the plan use just after a season opens? (issue #20704)
- 1 when the weeks ahead sell what the first weeks sold. `erp_stock_plan_season()` divides last year's units a day of the coming 56 days by last year's units per day in stock of the 56 days before them.
- Before, both were plain sums: from the middle of May to the middle of June a shop closed all winter read up to 2, so To order asked for up to twice what sells.
- The rule is the architect's (`workflow/decisions-made-product-373.md`).

## Who counts the days in stock?
- `erp_stock_plan_in_stock()`, for the speed and for the season: a day with stock 0 is left out with its units, a day with no row or with stock unknown counts as in stock.
- Under 14 days in stock in the earlier window (the speed's floor), or no unit sold on them: 1. One day with 30 units is no season.
- A product never out of stock has the same factor as before.

## What does the record know of a year ago?
- Rows are kept 430 days and the season reads back 420, so every day it needs is there once the site has recorded that long.
- Days filled in from orders have no stock (NULL): in the record's first year the opening still reads as a rise, up to 2.

## What about a product out of stock for weeks in both windows?
- The coming window counts every day, so 28 days without stock in each window give 0.5, where plain sums gave 1.

Tests: `tests/seasonal_shop_hunt_test.php`, `tests/erp_stock_plan_forecast_test.php`.

Related: docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-stock-plan-season-end.md
