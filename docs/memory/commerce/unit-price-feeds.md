---
name: unit-price-feeds
description: A product's content in the Google feed, the Merchant Center push, both RSS feeds and the structured data: units, two decimals, when nothing is sent, what Google documents
module: unit_price, product_feeds, merchant_center_push
---

## What is sent of a product's content?
- The Google feed and both `?rss=true` feeds send `unit_pricing_measure` and `unit_pricing_base_measure`, the push `unitPricingMeasure` and `unitPricingBaseMeasure`, a product page's JSON-LD a `UnitPriceSpecification` (#19491).

Related: docs/memory/commerce/product-content-unit-price.md, docs/memory/commerce/unit-price-shop-window.md, docs/memory/commerce/merchant-center-push.md
