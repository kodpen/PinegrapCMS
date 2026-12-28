---
name: affiliate-commission-base-currency
description: A market order's affiliate commission and recurring commission profile are written in base minor units, converted at the order's charged rate (pg_order_commission_base())
module: order_completion
---

## Which currency is an affiliate commission kept in?
- `commissions.amount` and `recurring_commission_profiles.amount` are base minor units: the Commissions screen, Edit Commission, My Account's Affiliate part and the status totals print them with `BASE_CURRENCY_SYMBOL` and add rows of many orders.
- `orders.commission` stays in the order's own currency, like the order's other figures (`order-currency-screens.md`).

## How is a market order's commission converted?
- `pg_order_commission()` works the figure out on the order's lines, which a market order prices in its charged currency (`market-cart.md`).
- `pg_order_complete_commission()` reads the order's `charged_currency` and `charged_rate` and passes the commission and each recurring profile's amount through `pg_order_commission_base()` (pure): rounded to a minor unit, then `pg_order_base_amount()`.
- A base order (no charged currency) keeps its figure. A foreign order with no known rate gives 0, so no commission row is written, as `pg_order_base_amount()` answers everywhere.
- A store-run renewal's commission is the profile's amount (`subscriptions-affiliate-commission.md`), so it is base too.

## What does a line earn on where the prices hold their tax?
- On its amount without its tax (`pg_order_commission_amount()`, by the order's own mark), so the same sale pays the same commission in a shop with "Prices include tax" and in one without. Before, the tax earned commission too.
- The commission of the order and the recurring commission profile alike; a renewal's commission is the profile's amount. The order discount, a gift card and the product's Commission Rate Limit count as before.
- Test: `tests/prices_with_tax_parasut_test.php`.

## What was the symptom?
- A 100.00 EUR order on a TRY store at 10% wrote a commission of 1000 minor units, shown and paid as 10.00 TRY instead of about 400.00 TRY.
- Test: `tests/order_commission_base_currency_test.php`.

Related: `affiliate-own-order.md`, `market-cart.md`, `order-currency-screens.md`
