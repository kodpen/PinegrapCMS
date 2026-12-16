---
name: subscriptions-market-currency
description: A store-run subscription of a market's order is charged in the order's currency, and its renewal orders are kept in that currency at the first order's rate
module: subscriptions, subscription_renewal
---

## Which currency is a subscription charged in?
- The currency the first order's lines are kept in: `pg_subscription_order_currency()` (`includes/fn/subscriptions.php`), the order's `charged_currency`, else the base. The amount (line price × quantity + line tax) is already in that currency.
- Before this fix `pg_subscription_checkout_create()` always wrote `BASE_CURRENCY_CODE`: a €50,00 subscription of a EUR market order was renewed by Stripe or iyzico as ₺50,00 on a lira store. Rows made before stay as written.

## Which currency is a renewal order in?
- `pg_subscription_renewal_order_write()` copies the first order's `market_id`, `charged_currency` and `charged_rate` (`pg_subscription_renewal_currency_columns()`, read by `pg_subscription_renewal_first_order()`), so its screens print it with `pg_order_money()` and sums read base at the rate sealed at the first checkout (`order-currency-screens.md`).

## What is left?
- The price notice (`pg_subscription_price_amount()`) compares the line price with `products.price` in base; for a subscription in another currency it reads two currencies as one. Not changed here.

## Tested?
- `tests/subscriptions_test.php` (`test_subscription_of_a_market_order_is_in_the_order_currency`), `tests/subscriptions_renewal_test.php` (`test_subscription_renewal_order_keeps_the_first_order_currency`).

Related: commerce/subscriptions-renewal.md, commerce/markets-overview.md, commerce/order-currency-screens.md
