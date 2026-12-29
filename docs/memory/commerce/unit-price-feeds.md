---
name: unit-price-feeds
description: A product's content in the Google feed, the Merchant Center push, both RSS feeds and the structured data (unit_pricing_measure, UnitPriceSpecification): units, two decimals, when nothing is sent
module: unit_price, product_feeds, merchant_center_push, seo
---

## What is sent of a product's content?
- The Google product feeds (TSV and XML) and both `?rss=true` feeds of a catalog page: `unit_pricing_measure` "250 g" and `unit_pricing_base_measure` "1 kg" (#19491, PR #22966). Before, a stored content went nowhere but the page.
- The Merchant Center push: `unitPricingMeasure` `{value: 250, unit: "g"}` (a number) and `unitPricingBaseMeasure` `{value: "1", unit: "kg"}` (an int64, so text). They go with the price: an account that sends only stock leaves them to the feed.
- A product page's JSON-LD: the offer's price stands in a `UnitPriceSpecification` with `referenceQuantity`.
- Not sent: the OpenAI feed and the marketplaces.

## Which function works it out?
- `pg_unit_price_google($product, $price, $currency)` (`includes/fn/unit_price.php`): `value`, `unit`, `base_value`, `base_unit`, or `null`. `$price` is the price paid, the sale price where there is one, in the currency it is sent in.
- `pg_unit_price_google_xml()` writes the two elements of a feed item, `pg_unit_price_jsonld_offer()` the offer, `pg_product_jsonld_unit_price()` reads the product for both Product builders.

## When is nothing sent?
- Where the page tells no unit price at that price (`product-content-unit-price.md`): no content, the content is the base, a gift card, a donation, under one smallest unit. A feed and its page agree.
- RSS: also with the Structured data switch off.
- A figure that must be rounded and is under one of its unit (0.125 m2): Google works the price per base out itself and 0.13 would give another than the page.

## How is the figure written?
- Google reads two decimals. More go in the next smaller unit where that is exact: 0.125 kg as 125 g, 0.375 l as 375 ml, 1.2345 m as 123.45 cm, 0.125 m3 as 125 l. Else rounded: 2.2235 m2 as 2.22.
- Units: `m2` is `sqm`, `m3` `cbm`, `piece` `ct`; the others are Google's own names. The base is always 1 of kg, l, m, sqm, cbm, ct.

## Why has such an offer no `price` of its own?
- Google reads `offers.price` first and passes the specification over when both are there; its example has the price only in the specification. A product without a content keeps `price` and `priceCurrency` on the offer. The site's own SEO check reads both places.
- `unitCode` is UN/CEFACT (GRM, KGM, MLT, LTR, MTK …, C62 for pieces), which Google reads beside its own names.

## What does it cost?
- The feed and the push name the columns in the product query they already run; an RSS feed reads its products' contents in one query; a product page's are already read for its price.

## What was it built from?
- Google Merchant Center Help 6324455 (measure) and 6324490 (base measure), the Merchant API v1 `ProductAttributes`, Search Central "Merchant listing", "Pricing with unit pricing measures"; read 2026-12-28. Google asks for the two in the EU, EFTA, the UK, Australia and New Zealand.
- Not tried on a live Merchant Center account.

Tests: `tests/unit_price_feeds_test.php`.

Related: docs/memory/commerce/product-content-unit-price.md, docs/memory/commerce/unit-price-shop-window.md, docs/memory/commerce/product-feeds.md, docs/memory/designer/product-page-jsonld.md
