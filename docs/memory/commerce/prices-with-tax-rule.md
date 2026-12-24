---
name: prices-with-tax-rule
description: "Prices include tax" (plan shop-prices-with-tax), the rule in code: which function works the tax out of a price, says what an order's tax adds to its total, gives a line without its tax
---

## Which functions hold the rule of prices that include their tax?
- `includes/fn/tax_inside.php`, pure and in whole numbers. Every place that prices a cart or reads an order asks them and works nothing out itself.
- `pg_order_tax_added($include, $tax)`: what an order's tax adds to its total, 0 when the prices hold it. Every sum of an order adds this, never `orders.tax`.
- `pg_line_amount_without_tax($include, $amount, $tax)`: a line's amount without its tax. The amount and the tax are of one kind: both before the order discount, or both after it.
- `pg_tax_lines_by_rule($include, $lines, $step)`: the lines' taxes under either rule; it takes and gives what `pg_tax_by_rate()` does. `pg_tax_inside_by_rate()` is the half for prices that hold their tax.
- `pg_price_without_tax($price, $rate, $step)`: the unit price of a buyer who pays no tax, `$rate` being the shop's own.

Related: docs/memory/plans/shop-prices-with-tax-rules.md, docs/memory/commerce/order-totals-overview.md, docs/memory/commerce/tax-automatic-rules.md
