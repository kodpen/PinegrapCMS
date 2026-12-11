---
name: markets-price-lists-hunt
description: Bug hunt of markets and price lists (#15001): offers at the fixed market price, order sums read in base, Mailchimp in the order currency; what read clean, what was left
module: markets, market_cart, market_prices
---

## What did the hunt fix (#15001)?
- An offer's product took the converted base price, not its fixed market price: `pg_market_cart_offer_row_for()` now takes a lookup (`market-prices.md`).
- Sums over orders that added a market's amounts as if they were base, now through `pg_order_base_sql()` (`order-currency-screens.md`): the VAT report's uninvoiced orders tax (`erp_vat_uninvoiced_orders()`), the API's `GET /reports/sales` six sums, the dashboard's revenue goal (`pg_dashboard_v2_goal_value()`), the dashboard's refunds owed (`pg_dashboard_ops_refund_summary()`), the Workspace scheduled check `sales_today`, Mailchimp's customer total spent.
- Mailchimp was sent every order with `currency_code` the base code and the order's own figures; it now sends `pg_order_amount_currency()`.
- Pinned by `tests/market_order_sums_test.php` and `tests/market_cart_test.php`.

## What read clean?
- `includes/fn/markets.php` (save, currency change refusal, delete, move), `markets_site.php` (rounding rules, visitor country, `pg_visitor_price()`), `market_cart.php` (state, conversions, sync, seal, typed amounts), `market_prices.php` (write, card, export, import columns), `order_currency.php` (base amount, display), the feed's `pg_product_feed_market_for()` / `_prices()`, `erp_order_invoice_currency()`, init.php's visitor market.

## What was left?
- The feed's sale price in a market takes the base saving converted off the fixed price; a percentage offer in the cart is now a percentage of the fixed price, so the two can differ by more than cents.
- `erp_storefront_on_account_pending()` sums `orders.total` in mixed currencies against a base limit: the known On Account gap of `markets-overview.md`.
- An import heading `price:<name>` is matched after `trim()` only; a market name saved with its inner spaces collapsed does not match a heading with doubled spaces.
