---
name: shipping-markup-from-methods
description: Where the shipping cost and delivery time in a product page's structured data come from when no Standard Shipping Rate is typed: which shipping methods are told, when no cost or no time is written
module: seo, seo_settings_fold
---

## Where does `shippingDetails` come from?
- A typed "Standard Shipping Rate" (SEO › Structured data) wins: one block for the merchant country, with the two Transit Time boxes, as before.
- Left blank: `includes/fn/shipping_markup.php` (loaded by `pg_product_merchant_jsonld_parts()` alone) builds a list from the shipping methods. The country is the method's zone's, not the merchant country. Architect (2027-01-01).
- The Transit Time boxes hold 1 and 3 on a shop that never touched them, so without a typed rate they are not read: a time nobody gave is not told.

## Which methods are told?
- On, inside their dates, sent to a street address, offered on some weekday, with a zone the product may go to.
- Left out: Protected, a pickup, a real-time or label service price, and a method a running offer without a code takes a discount from (the cart decides whether it applies).

## When is a cost written?
- Only when it is certain for one piece: `pg_shipping_markup_cost()`, the checkout's formula with a quantity of 1 (`shipping-rate-paths.md`): both base rates, both item rates, the product's extra shipping cost. A free shipping product still pays both base rates, as at checkout.
- No cost: a weight rate on a product with weight points, or a variable base rate. Google requires `shippingRate` in the block, so no cost is no block.
- The amount is the checkout's shipping line, tax as it stands there; in a market it is converted as the cart converts it, since the currency must be the offer's.

## When is a time written?
- Handling: the method's days and the product's preparation time; transit: its days and the country's. A part at 0 is left out, unless an End of Day Time says same day. Handling days that are not the whole week are `businessDays`, which schema.org has and Google's page does not name.
- None: both empty, no day it is sent on, goods on back order or pre-order. The entry then stands with its cost alone. Google lists `deliveryTime` as required for its shipping display, so that entry is valid but may not be shown there.

## Which countries and states?
- The zone is the checkout's (`pg_zone_address_zones()`). A country is told whole only if the cost is the same in every state a zone names. Else the named states alone, as `addressRegion`, in US, AU and JP, where Google reads it; elsewhere nothing.
- At most 10 entries (a zone may list 208 countries): the shop's country first, then the cheapest. Country codes that are not two letters are left out.

## What does it cost a page?
- Four queries on a product page, five where no merchant fact was set before; one or two in a shop with no such method. Lists carry no offer block, so nothing there. Measured on a sandbox.

Tests: `tests/shipping_markup_test.php`.

Related: docs/memory/commerce/shop-country.md, docs/memory/commerce/shipping-rate-paths.md, docs/memory/commerce/shipping-method-no-days-no-estimate.md, docs/memory/commerce/back-order-no-estimate.md
