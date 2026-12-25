---
name: prices-with-tax-papers
description: "Prices include tax" (plan shop-prices-with-tax) on a placed order's papers: receipt, mail, View Order, widgets, the panel's order, list, export and returns follow the order's mark
module: cart_tax_inside
---

## Which rule do an order's papers follow?
- The order's own mark, `orders.prices_include_tax`, never the setting: an order placed before the setting was turned reads as it did, in both directions.
- One order: `pg_order_include_tax($order_id)`. A list or an export reads the column with its orders in the one query, not once an order.

## What does a paper say where the prices hold the tax?
- The tax's amount said as included ("$21.10 included"), and a total it is not added to.
- The words are the same on the page, in the mail and in the plain text, in the customer's language; the tax is not named after one country's.

## What does a returned piece give back?
- Its share of what was paid, its tax inside. The pieces of a line and the lines of an order add up to what was paid, to the last hundredth.

Related: docs/memory/commerce/prices-with-tax-cart.md, docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/order-returns.md
