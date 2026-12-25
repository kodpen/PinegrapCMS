---
name: three-decimal-typed-doors
description: Where a third decimal typed in dinars (1.255) is refused by name beside the panel forms: product and market price import, refunds, minimum order, Catalog Manager, form fee, points, Workspace flow
module: order_currency, returns, minimum_order, market_prices, form_payments, store_credit_points
---

## What does a product file do with a price cell of 1.255 in a dinar shop?
- The row is refused and the report names its row and its column; the other rows go in. "1.250" is one and a quarter. In a shop whose currency has two decimals the cell is rounded to the hundredth as before.

## Which question does every other door ask?
- `pg_money_fraction_refusal()` with the text as it was typed; a cell of a file asks `pg_money_cell_refusal()`. The rules are in [[three-decimal-currencies]].
