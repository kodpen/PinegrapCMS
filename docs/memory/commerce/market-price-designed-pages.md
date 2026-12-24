---
name: market-price-designed-pages
description: How the designed Catalog List, Catalog Item View and Product carousel print, sort and filter by the price the cart charges in the visitor's market, a product's fixed price first
module: widgets_catalog, market_prices
---

## Which price do the designed catalog pages show in a market?
- The one the cart charges (`market-price-on-pages.md`): the product's fixed price in the market, else the base price converted and rounded by the market's rule, then the offer or the member's agreed price. One price for the card, the variant picked, the group card's "from" and range, the cross-sell items, the sort and the price filter.
- A visitor in no market, and a site without markets, get the same HTML and the same queries as before.

## What was wrong?
- The widgets converted a base amount that named no product, so a product with a fixed price of 120.00 showed 90.09 and cost 120.00 (#18974).

Related: market-price-on-pages.md, market-prices.md, market-site-prices.md, market-cart.md
