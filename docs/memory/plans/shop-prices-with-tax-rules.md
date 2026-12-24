---
name: shop-prices-with-tax-rules
description: Plan shop-prices-with-tax, the rules every step keeps: which amounts hold tax, the tax worked out of a price, the buyer who pays no tax, what a placed order keeps, turning it on
---

## Which amounts hold their tax?
- With the setting on (the `config_text` row `ecommerce_prices_include_tax`, read through one function), every amount typed as the price of something sold: a product's price and sale price, an option's addition, a quantity or contact-group price, a market's fixed price, a bundle's and a recurring price.
- A converted market price is the stored figure converted: it holds its tax too.
- Shipping fees, surcharges, instalment differences, gift cards and form fees stay as they are.

## How is the tax worked out of a price?
- A line's amount is `order_items.price` times its quantity, the order discount taken off as today. For the lines of one rate: tax = amount − amount × 100 / (100 + rate), rounded half away from zero, never with a float.
- Shared between the lines by `pg_tax_spread()`, in whole units in a currency without decimals. It is `pg_tax_by_rate()`'s twin and takes the same lines.
- The rate is the one the checkout charges this buyer today (`pg_tax_class_line_rate()`): the buyer's zone, the country list, the product's own rate and class. `order_items.tax_total`, `tax_rate` and `tax_country` are written as today.
- The order's total is its lines less the discount plus the fees. The tax is not added: one reader says what an order's tax adds to its total, and every place that sums an order asks it.

## What does a buyer who pays tax pay?
- The typed price, whatever their country's rate. The One-Stop Shop Report reads the tax as stored.
- A product that is not taxable, or whose own rate or class comes to 0, holds no tax: everybody pays its typed price.

## What does a buyer who pays no tax pay?
- The price less the tax inside at the shop's own rate. Who: the tax-exempt box, a reverse charge on a checked VAT number, an address in no tax zone and no listed country, a zone whose rate is 0.
- The shop's own rate is its country's zone with the product's own rate and class, the source `mp_shop_tax_state()` reads. A shop whose country is in no zone takes nothing out.
- Unit price = price × 100 / (100 + own rate), rounded half away from zero, per unit. The cart's price pass writes it to the line once the buyer is known to pay none, and writes the typed price back when that changes.
- So such an order is today's untaxed order: its lines hold what is paid, its tax is 0. The cart says in one line that the tax was taken out, with the amount.

## What does a placed order keep?
- `orders.prices_include_tax`, written at submit from the setting. Every reader of an order follows the order's mark, never the setting: an order placed before the switch reads as it did.
- A line's amount without tax: under the mark its amount less its `tax_total`, else its amount. One reader, used by the invoice, the reports and the API.
- A renewal keeps its first order's mark and amount. Under the mark a changed rate changes the tax inside, not what the subscriber pays: no price notice is sent for it.

## What happens when the setting is turned on or off?
- Owner (2026-12-24): the figures stay. No price is rewritten; turned on they are the price paid, turned off they get the tax on top again.
- Placed orders and running subscriptions keep their rule. An open cart follows the setting at its next pass and tells the buyer the total moved, as it does for a changed price.
- Every marketplace listing gets a price send.
- The question before the switch says so with the shop's own example: one product's name, its price, and what a buyer pays before and after.

## What do the texts say?
- "Tax included" beside a price, "Includes tax" with the amount on an order's papers: the tax is not named after one country's (`lang()`, Turkish through `tr_add.php`).

Related: docs/memory/plans/shop-prices-with-tax.md, docs/memory/commerce/tax-eu-standard-rate.md, docs/memory/commerce/marketplace-price.md
