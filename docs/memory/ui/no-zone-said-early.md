---
name: no-zone-said-early
description: Products that ship nowhere are said by the dashboard's greeting line, the set-up step "Taxes and shipping" and the without_zone filter of GET /products: who reads it, which comes first
module: product_list
---

## Where is a shop told that goods ship nowhere, before a buyer meets it?
- On the products list (`ui/product-list-no-zone.md`), in the dashboard's greeting line, in the set-up step "Taxes and shipping", and in the filter `without_zone` of `GET /products` and the MCP tool `products_list`.
- All ask `pg_product_no_zone_where()`. The greeting and the step count with one query, `pg_product_no_zone_on_sale()`: products on sale, not in the Recycle Bin, and whether the store has a zone at all.
- Nothing is said while the Shipping switch is off, or in a shop with nothing shippable on sale (services, downloads, bookings).

## What does the greeting line say?
- "{n} products on sale cannot be shipped to any address …", with the link to "Shippable Without a Zone"; with no zone in the store, that nothing can be shipped, with the link to Create Zone (`pg_dashboard_brief_no_zone_advice()`). Tier 1, beside out of stock, for those who may open the products list.
- The view lists products off sale too, so it can hold more than the sentence counts.

## What does the set-up step say, and in which order?
- No zone (`no_zone`, opens Create Zone), no shipping method reaches a country (`none`, `no_shipping_method`), products on sale without a zone (`products_no_zone`, opens the view), no tax zone (`no_tax_zone`). What stops an order comes before a tax not charged.
- The first zone is given to every shippable product, so `products_no_zone` is met after a later zone was made or a zone was deleted.

## What is not said here?
- A zone that has no country is still a zone: the zones list marks it "No country" (`ui/zone-no-country-and-fee-help.md`), and the step says "No shipping method reaches a country yet" when no other zone is left to a method.

Related: docs/memory/ui/launch-journey-taxes-shipping.md, docs/memory/commerce/product-shipping-zones-default.md
