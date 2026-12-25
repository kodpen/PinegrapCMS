---
name: product-insights-hunt
description: Bug hunt of Edit Product's Performance card and Carts and interest (2026-12-17): revenue in charged currencies, conversion over 100%, the till's open sale as a cart; what read clean, what is left
module: product_insights
---

## What was fixed?
- Revenue added a line of a web order charged in another currency (Markets) as if it were base units, and left out a marketplace order whose rate was known. It now reads every line through `pg_product_insights_revenue_sql()`: the order's `charged_rate` as other sums do (`order-charged-currency.md`), 0 with no rate or for a marketplace order not yet filled.
- Conversion counted marketplace orders and counter sales, which have no view on the site, so a product sold mostly on a marketplace showed 300% and more. It now counts orders placed on the site (`web_orders`, `pg_product_insights_web_order_sql()`) and is capped at 100%.
- A counter sale left open at the till (`orders.type = 'local'`) counted under Left in carts and In open carts; the cart mail already treats it as the till's cart (`pg_abandoned_order_lines_sql()`). `pg_product_insights_cart_where()` leaves it out.

## What read clean?
- Periods: midnights and month starts in PHP's zone across a DST change; the content rollup writes `stat_date` in the same zone. Bounds and the `INTERVAL()` fold: no gap or shifted bar; All counts sales older than its chart.
- Counted orders: complete or exported, no `cancelled_at`, not refunded in full; saved-for-later lines are left out of sales. No division by zero (change, share, conversion).
- The ten-minute keep: keyed by product, period and margin flag, in the person's session only.
- Gate: Edit Product's own (role below 3 or `manage_ecommerce`); margin only where the Profit card shows. Favourites count account and visitor rows alike (`cookie_token` is `''`, never NULL).
- Every read starts from an index named in `product-insights-module.md`.

## What is left?
- Revenue is printed with the base symbol and the decimals of the base currency, the same as the rest of the panel (`commerce/whole-unit-currency-printing.md`).
- Returns count only returns of counted orders, so a fully refunded order's return is in neither Units sold nor Returns.

Related: docs/memory/commerce/product-insights.md, docs/memory/commerce/product-insights-module.md
