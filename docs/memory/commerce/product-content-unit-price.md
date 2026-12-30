---
name: product-content-unit-price
description: A product's content (content_amount, content_unit) and the price per kilo, litre, metre or piece worked out from it: the module, when there is none, the rounding, what copies the content
module: unit_price
---

## Where is a product's content kept?
- `products.content_amount` (`DECIMAL(12,4)`, `NULL` for none) and `products.content_unit` (`mg g kg ml cl l cm m m2 m3 piece`, `''` for none), 2026.11.0. Every product had none when the columns came. Each variant is a product row and has its own.
- `products.weight` is the gross shipping weight; the content is never read from it or suggested by it.
- The two go together: an amount without a unit is refused, and a unit without an amount (`pg_product_content_parse()`).

## Which functions does the module have?
- `includes/fn/unit_price.php`, loaded by `functions.php`:
- `pg_product_content_ready()`: the upgrade has added both columns. Ask it before a query names them.
- `pg_product_content_units()`: each unit with its base and the power of ten between them.
- `pg_product_content_parse($amount, $unit)`: `null` for none, `false` for a refusal, else amount (`'0.75'`, no closing zeros) and unit, ready to store. The amount is a plain decimal with a point; the product screen reads a typed comma itself (`product-content-screen.md`), what a person typed elsewhere goes through `pg_product_content_read()` first (`product-content-doors.md`).
- `pg_unit_price($price, $product, $step, $none)`: whole hundredths, or `null` for none; `$none` is then filled with why (`content`, `kind`, `price`, `base`, `under`, `over`).
- `pg_unit_price_text($price_text, $unit)` gives "359.60 / kg", `pg_product_content_text($product)` gives "Content: 250 g".
- What a page calls to write it beside a price: `unit-price-shop-window.md`; in the cart and as a binding: `unit-price-cart-line.md`.

## How is it worked out?
- Shown price x base / content, base always 1 kg, 1 l, 1 m, 1 m2, 1 m3 or 1 piece, rounded once, half away from zero, to the currency's smallest unit: `$step` is `pg_currency_minor_step()` of the currency the price is shown in, and `$price` is that shown price, not the stored one.
- 89.90 for 250 g is 359.60; 129.50 for 0.75 l is 172.67; 499 yen for 330 ml is 1,512 yen.
- The division goes digit by digit on whole numbers. A product of price and base would pass a 64-bit integer: 21 million x 1 kg in mg at four places.

## When is there none?
- No content or an unknown unit; the content equals the base (1000 g, 100 cm); a price of 0 or below; exactly under one smallest unit, before rounding (1.99 for 1000 pieces); above 2147483647; a gift card; a donation.

## What copies the content?
- `pg_product_copy_extra_sql()`: Duplicate on Edit Product, Duplicate Product Group and the bulk Duplicate Products.
- A variant added to a set takes it when all members have the same (`pg_variant_change_columns()`); else the card says they differ in Content.

## What is left out?
- A base of 100 g, 100 ml or 100 pieces: a third column, asked of the owner when a shop wants it.
- A stock unit with a conversion ("1 box = 2.22 m2", #20743).
- The marketplaces and the OpenAI feed (`unit-price-feeds.md`).

Related: docs/memory/commerce/product-content-doors.md, docs/memory/commerce/product-duplicate.md, docs/memory/commerce/variant-set-later-changes.md
