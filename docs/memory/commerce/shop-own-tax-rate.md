---
name: shop-own-tax-rate
description: The shop's own tax rate with no buyer known (pg_shop_own_tax_state()): its country's zone, else the EU list under Rates by the buyer's country; who reads it, who stays on the zone (#19976)
---

## What is the shop's own rate?
- What the checkout charges a buyer in the shop's own country that day: the country's tax zone (0 included), else, while "Rates by the buyer's country" is on, the EU list's rate. A shop with neither has none.
- A product's own rate and its Rate Class count as at the checkout (`product-tax-class.md`).

Related: docs/memory/commerce/tax-eu-standard-rate.md, docs/memory/commerce/marketplace-price.md, docs/memory/commerce/cart-tax-estimate.md
