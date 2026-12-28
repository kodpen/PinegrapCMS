---
name: product-unit-price
description: Plan (owner 2026-12-28, poll 614, #19491): a product's content amount and unit, and the price per kilo, litre, metre or piece beside its price; steps UP1-UP7
---

## What is it for?
- A shop that sells 250 g of coffee or 0.75 l of oil has to show the price per kilo or litre beside the price (EU 98/6/EC; the Turkish price label rule). Nothing held a product's content (#19491).
- Owner (2026-12-28): `workflow/decisions-made-product-418.md`; schema `decisions-made-schema-139.md`. No sale by a part of a unit.

## What holds for every step?
- `products.content_amount` and `products.content_unit` (mg g kg ml cl l cm m m2 m3 piece); each variant is its own row and has its own content. `products.weight` is the gross shipping weight and is never read for it.
- The base is always 1 kg, 1 l, 1 m, 1 m2, 1 m3 or 1 piece. Unit price = shown price x base / content, rounded once, half away from zero, to the currency's smallest unit (89.90 for 250 g: 359.60 a kg).
- Not shown: without a content, when the content equals the base, under one smallest unit, above 2147483647, on a gift card or a donation, beside a struck or reference price.
- It follows the price it stands beside: its tax, an offer, a price list, a customer's price, a market's price. A bundle only from its own content; a subscription from one delivery.
- A group card shows the unit price of the variant whose price it shows; several variants at that lowest price with different contents: nothing.
- Never stored on an order and never part of a total. Shown on the cart and checkout line, not in totals, order pages, mails or printed papers.
- One module, `includes/fn/unit_price.php`; the line stands inside the price tokens as "Tax included" does (`includes/fn/tax_note.php`), one read a list. Words "{price} / kg" and "Content: 250 g" through `lang()` and `_sdT()`.
- A field never shows before it has an effect: the product screen comes after the shop window.

## Which steps? (claim as `[plan:product-unit-price] UP1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- UP1 (S) `free` The migration step, the module with its tests (the rounding cases, the refusals), `duplicate_product()`. No screen.
- UP2 (M) after UP1: the shop window. The product page, designed and classic, with the variant switch; catalog, search, favourites, cross-sell, the order form. One small muted line under the price, before "Tax included". Screen and speed check.
- UP3 (S) after UP2: the product screen. In the "Name and price" card a "Content" switch row under Compare-at Price: Amount, Unit and one live line ("359.60 / kg"); on each variant's edit screen in a variant set. Screen check.
- UP4 (M) after UP2: the cart and checkout line, the designer's bindings `__unit_price` and `__content` beside Price, the canvas samples.
- UP5 (M) after UP2: import, export, the products API and MCP (the content fields, `unit_price` read only), the storefront cart API (`unit_price_per_base`), the assistant's change card ("Content", old to new).
- UP6 (S) after UP2: the Google feed and the Merchant push (`unit_pricing_measure`, `unit_pricing_base_measure`; the measure with at most two decimals, so 0.125 kg goes as 125 g), both RSS feeds, structured data (`UnitPriceSpecification`). It shares `widgets_catalog.php` with UP2 and UP4.
- UP7 (S) after all, by the architect: the lasting lines to `commerce/`, this file deleted.

## What is left out?
- A base of 100 g, 100 ml or 100 pieces (a third column, asked of the owner when a shop wants it); a stock unit with a conversion ("1 box = 2.22 m2", #20743); a content suggested from the shipping weight; the marketplaces and the OpenAI feed.

Related: docs/memory/commerce/flooring-shop-hunt.md, docs/memory/commerce/products-variant-model.md
