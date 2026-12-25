---
name: prices-with-tax-doors
description: "Prices include tax" (plan shop-prices-with-tax) outside the web checkout: the counter sale and POST /orders, a subscription's renewals, a payment service's basket, the price sent to a marketplace
module: subscriptions
---

## Which rule does an order follow that no cart placed?
- A counter sale (Create Order) and `POST /orders` take the shop's setting once, when the sale is completed, and write it to `orders.prices_include_tax` with the figures. A renewal takes its first order's mark, whatever the setting says that day. A marketplace's order is stored as its connector gives it, mark 0.
- Whoever reads one of them afterwards asks `pg_order_include_tax($order_id)`.

## What does a counter sale cost when prices include tax?
- The price typed is the line's amount with its tax; the net and the tax are worked out of it at `local_sale_line_rate()`, and the total is the sum of what was typed.
- A sale under "Tax-Exempt" pays each price without the shop's own rate for the product, no tax.
- "Prices at the till without tax" stays a view: it changes what the screen shows, not the total.

## What does a subscription charge?
- Under the first order's mark the amount is the unit price times the quantity, its tax inside. A changed rate changes the tax inside and not the amount, so no price notice is sent for it; a changed price is told as before.
- A buyer who pays no tax is charged the product's price without the shop's own rate, so a VAT id that ends moves the amount to the full price, told ahead.

## What does a payment service's basket add up to?
- To the amount charged: under the mark the lines hold their tax and none is added to them.

## Which price goes to a marketplace?
- The stored price as it is, the rate beside it (`mp_product_vat_rate()`). The setting is part of `mp_pricing_tax_key()`, so turning it on or off sends every price again.

Related: docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/prices-with-tax-cart.md, docs/memory/commerce/marketplace-price.md, docs/memory/commerce/subscriptions-renewal-tax-rate.md
