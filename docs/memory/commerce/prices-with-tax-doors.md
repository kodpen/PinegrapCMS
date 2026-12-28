---
name: prices-with-tax-doors
description: "Prices include tax" (plan shop-prices-with-tax) outside the web checkout: the counter sale and POST /orders, a subscription's renewals, a payment service's basket, the price sent to a marketplace
module: local_order, subscription_renewal, subscription_own_currency, marketplace_pricing_settings
---

## Which rule does an order follow that no cart placed?
- A counter sale (Create Order) and `POST /orders` read the shop's setting once with their lines (`local_sale_lines()`, `api_orders_create()`), and completion writes the rule of those lines to `orders.prices_include_tax`. A renewal takes its first order's mark, whatever the setting says that day. A marketplace's order is stored as its connector gives it, mark 0.
- Whoever reads one afterwards asks `pg_order_include_tax($order_id)`.

## What does a counter sale cost?
- What the web checkout charges, to the minor unit, under both rules: `tests/prices_with_tax_doors_test.php` rings one table of carts up at the three doors (euro, whole yen, dinar).
- `pg_local_order_lines($rows, $exempt, $include)` gives a line's `amount` (price times quantity), `net`, `tax`, `gross`, and `unit_net` / `unit_gross` for display; `orders.subtotal` is the sum of the amounts, as on a web order.
- A sale under "Tax-Exempt" pays each price without the shop's own rate (`pg_local_order_untaxed_rate()`), kept on the line; switched off, the typed price comes back.
- "Prices at the till without tax" stays a view: it changes what the screen shows, not the total.
- `POST /orders` takes no price: a line costs the catalogue price or the account's agreed one.

## What does a subscription charge?
- Under the first order's mark the unit price times the quantity, its tax inside. A changed rate moves the tax inside from the next charge and tells nobody; a changed price is told as before.
- `pg_subscription_price_today()` adds `include_tax` and `own_rate`; `pg_subscription_unit_price()` turns a typed price into what this buyer pays. A buyer without tax pays it without the shop's own rate, so a VAT id that ends moves the amount to the full price, told ahead, and a changed own rate moves theirs.
- In its own currency the price kept in the notice is the one with its tax; put back on a line sold without tax it can be a minor unit off the first typed price.
- A subscription of before the setting goes on with the tax on top of the product's price, although the shop reads that price with its tax by now.

## What does a payment service's basket add up to?
- `pg_payment_basket_shares()` (driver.php) shares an amount over the lines charged today, none at or below 0. iyzico's basket adds up to its `price` (the goods); the discount, the shipping and a gift card move `paidPrice` beside it, as its API asks.
- PayTR's adds up to the amount charged under the mark; with the tax on top it is as it was, the goods alone.
- PayPal's older two requests add items, shipping and tax up: a tax the items hold is sent as 0 there.

## Which price goes to a marketplace?
- The stored price, the rate beside it (`mp_product_vat_rate()`) as before; rules, floor and margin start from it. Turning the setting changes `mp_pricing_tax_key()` (" in" at its end), so the scheduled job sends again every listing whose price or tax it moves; one with an own price or without tax does not move.

## And their invoice?
- With the ERP on, the invoice of a counter sale and of a renewal is what was paid, by the order's own mark (`erp/prices-with-tax-books.md`; confirmed 1, 2026-12-25).

Related: docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/prices-with-tax-cart.md, docs/memory/commerce/marketplace-price.md, docs/memory/commerce/subscriptions-renewal-tax-rate.md
