---
name: prices-with-tax-rule
description: "Prices include tax" (plan shop-prices-with-tax), the rule in code: which function works the tax out of a price, says what an order's tax adds to its total, gives a line without its tax
module: tax_inside
---

## Which functions hold the rule of prices that include their tax?
- `includes/fn/tax_inside.php`, pure and in whole numbers (`tests/tax_inside_test.php`). Every place that prices a cart or reads an order asks them and works nothing out itself.
- `$include` is the rule: `orders.prices_include_tax` for a placed order, `pg_prices_include_tax()` only while a cart is priced. Empty is the tax on top, and each function then answers what the shop charged before.
- `pg_order_tax_added($include, $tax)`: what an order's tax adds to its total, 0 when the prices hold it. Every sum of an order adds this, never `orders.tax`; a refund's sum too.
- `pg_line_amount_without_tax($include, $amount, $tax)`: a line's amount without its tax. The amount and the tax are of one kind: both before the order discount (`order_items.tax_total`), or both after it (`pg_order_line_charged_taxes()`).
- `pg_line_amount_without_tax_sql($amount, $tax, $orders)`: the same in a query that sums; `pg_line_include_tax_select_sql()` puts the order's mark on each row of an `order_items` query.
- `pg_tax_lines_by_rule($include, $lines, $step)`: the lines' taxes under either rule; it takes and gives what `pg_tax_by_rate()` does, so a caller of that one changes its call alone. `pg_tax_inside_by_rate()` is the half for prices that hold their tax.
- `pg_price_without_tax($price, $rate, $step)`: the unit price of a buyer who pays no tax. `$rate` is the shop's own for the product; the module looks no rate up, finding it is the caller's (the cart's price pass). 0 leaves the price as typed.
- The shop's own rate is what `pg_tax_rate_for_buyer_address()` answers for the shop's own country and state that day (its zone first, else the country list when "Rates by the buyer's country" is on), with the product's own rate and class. Only a shop with neither takes nothing out.

## Where is the shop's setting?
- The config_text row `ecommerce_prices_include_tax`: `1` is on; no row, `0` or an empty value is the tax on top. The baseline holds no row.
- Only `pg_prices_include_tax()` reads it, from the database at every call: `pg_config_text()` keeps its first answer for the request and `pg_config_text_save()` does not clear it, so the old rule would stand after a save. Read it once for a cart and hand it on.

## How is it rounded?
- Once, half away from zero, on the exact quotient. In a currency without decimals `$step` (100) is part of the divisor: 367 yen at 8.1 % hold 27.4995, so 27; rounded to hundredths first it would be 28.
- The tax is worked out once a rate on the sum of its lines and shared by `pg_tax_spread()`, so a refund's pieces share a line's tax the same way and add up.

## Who reads it?
- The cart and the checkout (`commerce/prices-with-tax-cart.md`), a placed order's papers and its returns (`commerce/prices-with-tax-papers.md`); the shop window, the price labels of the panel and the products and orders routes (`commerce/prices-with-tax-window.md`). Counter sales, renewals, payment baskets and marketplaces (`commerce/prices-with-tax-doors.md`); the ERP and the reports (`erp/prices-with-tax-books.md`). The supplier feed's price rule (`commerce/supplier-feed-price-rule.md`).

Related: docs/memory/commerce/prices-with-tax-cart.md, docs/memory/plans/shop-prices-with-tax-rules.md, docs/memory/commerce/order-totals-overview.md, docs/memory/commerce/tax-automatic-rules.md
