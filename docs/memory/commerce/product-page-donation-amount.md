---
name: product-page-donation-amount
description: The product page asks for the amount of a donation without a price (#22730): the box on both product pages, what catalog_detail.php refuses, variants, old layouts
module: donation_amount
---

## How is a donation without a price given from its product page?
- The page draws an amount box (`donation_amount`, the visitor's currency beside it) above Add to Cart in place of the quantity box, on the Product Detail widget and on the classic Catalog Detail page. No design or layout file has to change for it.
- `catalog_detail.php` reads it as the order form reads `donation_<id>`: `pg_parse_amount()`, then `pg_market_cart_typed_minor()`, refused by `pg_donation_amount_refusal()` (blank, unreadable, not above 0, too large, finer than the currency). The line is one unit of the amount; a posted quantity counts for nothing.
- A refusal goes back to the page the form was on, with its sentence and what was typed still in the box.
- Before #22730 no product page had a box: Add to Cart loaded the page again without a word.

## Which products?
- `pg_catalog_product_open_amount()` with no price in the visitor's market either (`pg_donation_open_here()`): a market's fixed price makes it a donation with a price, added at price × quantity as before.

## Why?
- Issue #22730: a shop that takes gifts through its product pages got none, and the visitor was not told why.

Related: docs/memory/commerce/supporter-gives-hunt.md, docs/memory/commerce/market-cart-donations.md
