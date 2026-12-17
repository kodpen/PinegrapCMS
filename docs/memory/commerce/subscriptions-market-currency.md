---
name: subscriptions-market-currency
description: A store-run subscription of a market's order is charged in the order's currency, and each renewal order is kept in that currency at the rate of its own day
module: subscriptions, subscription_renewal
---

## Which currency is a subscription charged in?
- The currency the first order's lines are kept in: `pg_subscription_order_currency()` (`includes/fn/subscriptions.php`), the order's `charged_currency`, else the base. The amount (line price × quantity + line tax) is already in that currency.
- Before this fix `pg_subscription_checkout_create()` always wrote `BASE_CURRENCY_CODE`: a €50,00 subscription of a EUR market order was renewed by Stripe or iyzico as ₺50,00 on a lira store. Rows made before stay as written.

## Which currency and rate is a renewal order written with? (#15913)
- Architect (2026-12-17): `pg_subscription_renewal_order_write()` keeps the first order's `market_id` and `charged_currency` and writes `charged_rate` as a checkout does: `pg_order_charged_for(<charged currency>, <renewal date>)` (`pg_subscription_renewal_currency_columns()`, pure). Whatever that answers is written, 0 included; never the first order's rate.
- The amount charged does not change: the renewal is the same figure in the subscription's currency; only its base value follows the day.
- Why: `orders.charged_rate` is the rate of the order's own day (`order-charged-currency.md`). Copying the first order's rate made the renewal's ERP invoice, ledger row, base-currency VAT and the e-document's rate read a months-old rate under the renewal's date.
- Renewal orders written before stay as they are: an invoice may already stand on them.
- The renewal's affiliate commission is the recurring profile's amount, already in base (`subscriptions-affiliate-commission.md`); it does not read the renewal's rate.

## What is left?
- The price notice (`pg_subscription_price_amount()`) compares the line price with `products.price` in base; for a subscription in another currency it reads two currencies as one. Not changed here.

## Tested?
- `tests/subscriptions_test.php` (`test_subscription_of_a_market_order_is_in_the_order_currency`), `tests/subscriptions_renewal_test.php` (`test_subscription_renewal_order_keeps_the_first_order_currency`: the day's rate, 0 written, base unchanged).

Related: commerce/subscriptions-renewal.md, commerce/markets-overview.md, commerce/order-currency-screens.md
