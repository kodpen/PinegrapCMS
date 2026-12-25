---
name: erp-stock-plan-season-end
description: Stock Planning in the last days of a season: when last year's coming weeks sold next to nothing the season factor is 0.5, not 1; when it stays 1
---

## Which factor does the plan use when the season is over?
- 0.5, the lower bound, when last year's coming 56 days sold under 10 units, had at least 14 days in stock, and the 56 days before them sold 20 or more (`erp_stock_plan_season()`).
- Before, under 10 units in either window gave 1: the factor was 0.5 while some open days were left ahead and went back to 1 in the last ones, so To order doubled just before the shop closed.

## When does it stay 1?
- Last year's coming weeks were without stock: nobody could buy, so they say nothing about the demand.
- The earlier window is the thin one: the product may have been new then.

## And just after the opening?
- Both windows are read per day in stock (`erp-stock-plan-season-opening.md`), but the days after the coming window's last day in stock count, so a product sold out at its season's end still reads 0.5.

Tests: `tests/seasonal_shop_hunt_test.php`, `tests/erp_stock_plan_forecast_test.php`.

Related: docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/commerce/seasonal-shop-hunt.md
