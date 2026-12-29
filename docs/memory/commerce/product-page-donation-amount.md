---
name: product-page-donation-amount
description: The product page asks for the amount of a donation without a price (#22732): the box on both product pages, what catalog_detail.php refuses, variants, old layouts
module: donation_amount, product_donation_box
---

## How is a donation without a price given from its product page?
- The page draws an amount box (`donation_amount`, the visitor's currency beside it) above Add to Cart in place of the quantity box, on the Product Detail widget and on the classic Catalog Detail page (system layout and a site's own layout file). No design or layout file has to change: `pg_product_donation_place()` finds the button.
- `catalog_detail.php` reads it with `pg_product_donation_read()` as the order form reads `donation_<id>`: `pg_parse_amount()`, `pg_market_cart_typed_minor()`, refused by `pg_donation_amount_refusal()` (blank, unreadable, not above 0, too large, finer than the currency). The line is one unit of the amount; a posted quantity counts for nothing.
- A refusal goes back to the page the form was on, with its sentence and what was typed still in the box; a variant's comes back to that variant (`drawn_address`).
- No "0.00" and no empty "( )" is shown as its price.
- Before #22732 no product page had a box: Add to Cart loaded the page again without a word.

## Which products?
- `pg_product_donation_asked()`: selection type donation and no price in the visitor's market either. A donation with a price is added at price × quantity as before.

## What of a group such as "20 / 50 / another amount"?
- The variant script shows the amount box or the quantity box for the variant picked (`data-pg-variant-flag`: `amount_asked`, `quantity_asked`).
- The classic page has no such switch: both boxes stand, and the amount's label names the product it is for ("Amount: Another amount").

## And the Order Form page?
- Its drop-down layout has the same box (`pg_product_donation_list_box()`), on both classic layouts and in the widget (#22836); beside products with a price its label names the donations it is for. The list layout has a box in each row (`donation_<id>`).

## Why?
- Issue #22730: a shop that takes gifts through its product pages got none, and the visitor was not told why.

Related: docs/memory/commerce/supporter-gives-hunt.md, docs/memory/commerce/market-cart-donations.md
