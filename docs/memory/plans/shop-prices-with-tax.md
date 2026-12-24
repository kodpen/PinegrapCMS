---
name: shop-prices-with-tax
description: Plan (owner 2026-12-23 and 24): a shop setting "Prices include tax"; the price typed is the price paid, the tax is worked out of it; steps PT1-PT8
priority: 7
---

## Why?
- A price is stored without tax and the checkout adds the tax: a shop shows 129.00 and asks 153.51. Where a consumer price is stated with its tax the shop window is wrong, and since `install-asks-country` a new shop in Germany, Spain or France starts with a tax zone.

## What is decided?
- Owner (2026-12-23 and 24): `workflow/decisions-made-product-332.md`; the order's column and the setting's row: `workflow/decisions-made-schema-100.md`. No other schema change: a step that seems to need one stops and asks.
- The arithmetic, who pays what and what a placed order keeps: `shop-prices-with-tax-rules.md`. Every step keeps it.
- A running site changes nothing until its owner turns the setting on. No step before PT7 offers the setting: tests set the value themselves.

## Which steps are there? (claim as `[plan:shop-prices-with-tax] PT1 — …`)
The plan's holder marks lines `free`; a line without the word waits. Red tests first; each PR writes a file `commerce/prices-with-tax-<part>.md`.

- PT1 (M) `free` The rule and the column. The schema step of part 100, in `baseline.sql` too, rerun twice on a dev database; the setting is a `config_text` row, not a column.
  - A new module `includes/fn/tax_inside.php` with the pure functions of the rules file, and one table test: the same cart under both rules, a taxed and an untaxed buyer, two rates, an order discount, a currency without decimals.
- PT2 (M) after PT1: the cart. `update_order_item_taxes()` and `update_order_item_prices()` follow the rule; the checkout, the one-page checkout, the express order and its live totals; `submit_order()` writes the order's mark.
  - Offers, minimum orders and free-shipping thresholds compare with the lines as the order holds them.
- PT3 (M) after PT2: an order's papers. The receipt, its mail and plain text, View Order, the order preview, My Account, the orders list and export say "Includes tax" with the amount in place of a tax added; refunds and returns take the line's share.
- PT4 (M) after PT2, beside PT3: the other doors. The counter sale and `POST /orders`; a renewal keeps its first order's mark; payment drivers that send a basket send lines that add up to the total.
  - Marketplaces: `mp_product_price()` sends the stored price, the rate beside it stays; an imported order is stored as its connector gives it, as today.
- PT5 (M) after PT3: the books. The order's ERP invoice, its returns and the profit pass take a line's amount without tax from the one reader; the Order Report, the sales routes, goals and the One-Stop Shop Report count the same.
- PT6 (M) after PT2: the shop window. Product page, lists, search and cart say "Tax included" beside a price the software draws; feeds and structured data send the price as stored.
  - Edit Product, the quick edit and a change card name the price "with tax"; the products and orders routes, their schema and the MCP tools say `prices_include_tax`. No new permission.
- PT7 (S) after PT3 to PT6: the switch. Site Settings › Commerce, beside Tax: a `pg-switch` row "Prices include tax" with one sentence under it; turning it on or off asks once and says what changes.
  - A new installation starts with it on in every country but the United States and Canada, one list in `includes/fn/install_region.php`; the release notes get one line. The screen is opened on a sandbox.
- PT8 (S) after all, by the architect: `commerce/tax-automatic-rules.md` and `subscriptions-renewal-tax-rate.md` corrected, an overview file, this plan deleted.

## What is not in the plan?
- Tax on the shipping fee, a surcharge or a form fee: none is charged today. A setting a market, a contact group or a product.
- A second figure, "without tax", in the shop window.

Related: docs/memory/plans/shop-prices-with-tax-rules.md, docs/memory/plans/install-asks-country.md, docs/memory/commerce/tax-automatic-rules.md
