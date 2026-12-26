---
name: no-zone-said-early
description: Products that ship nowhere are said by the dashboard's greeting line, the set-up step "Taxes and shipping" and the without_zone filter of GET /products: who reads it, which comes first
module: product_list
---

## Where is a shop told that goods ship nowhere, before a buyer meets it?
- On the products list (`ui/product-list-no-zone.md`), in the dashboard's greeting line, in the set-up step "Taxes and shipping", and in the filter `without_zone` of `GET /products` and the MCP tool `products_list`.
- All ask `pg_product_no_zone_where()`. The greeting and the step count with one query, `pg_product_no_zone_on_sale()`: products on sale, not in the Recycle Bin, whether the store has a zone with a country (`has_zone`), and any zone (`any_zone`).
- Nothing is said while the Shipping switch is off, or in a shop with nothing shippable on sale (services, downloads, bookings).

## What does the greeting line say?
- "{n} products on sale cannot be shipped to any address …", with the link to "Shippable Without a Zone"; with no zone in the store, that nothing can be shipped, with the link to Create Zone; with zones and no country in any, the same with the link to All Shipping Zones (`pg_dashboard_brief_no_zone_advice()`). Tier 1, beside out of stock, for those who may open the products list.
- The view lists products off sale too, so it can hold more than the sentence counts.

## What does the set-up step say, and in which order?
- No zone (`no_zone`, opens Create Zone), zones without any country (`zones_empty`, opens All Shipping Zones), no shipping method reaches a country (`none`, `no_shipping_method`), a zone with goods on sale that no method serves (`zones_no_method`, opens All Shipping Methods), products on sale without a zone that has a country (`products_no_zone`, opens the view), no tax zone (`no_tax_zone`). What stops an order comes before a tax not charged.
- The first zone is given to every shippable product, so `products_no_zone` is met after a zone was emptied or deleted, or when a product's zones were taken out.

## What does `without_zone` answer?
- true: the goods above, on sale or not, whatever the Shipping switch says; false: every other product, downloads included. `products_list` takes the same parameter.

## What is not said here?
- A zone that no shipping method serves: a product in it alone is refused at checkout too, and is not counted here. Such a zone is said by its own name (`ui/zone-without-method.md`).

Tests: `tests/no_zone_said_early_test.php`.

Related: docs/memory/ui/launch-journey-taxes-shipping.md, docs/memory/commerce/product-shipping-zones-default.md
