---
name: unit-price-hunt
description: Bug hunt of a product's price per kilo, litre, metre or piece at every place it stands (2026-12-31, #23845): the import fault fixed, what read clean, what was left
module: unit_price
---

## What was fixed?
- An import that changed only a product's content did not queue the product for Google Merchant Center, so Google kept the old `unitPricingMeasure` until the daily feed job. The two content columns now queue it (`marketplace-product-import-queue.md`).

## What was held against a figure worked out by hand and read clean?
- On a sandbox, contents in g, kg, ml, l, pieces and 2.2235 m2, the same products at every place: classic and designed list, product page, both searches, Favourites, order form, cart, Express Order, products bought together.
- With: an offer of 15%, a quantity price from 5 pieces, a dealer's 20%, a picked currency (EUR, JPY), a market in EUR with prices ending in 99 and a fixed price, a market in yen, "Tax included", and the site in Turkish, English and German.
- A variant set: the card and the page before a choice, then each variant picked in a browser, at 1440 and 390 px; a variant of 1 kg has no line.
- The designer's Unit price and Content bindings: the line stands once, follows the variant, and leaves no box when empty.
- The product screen's live line: comma and point, grouping marks, refusals, the offer price, a price typed and not saved.
- The label's two fields, the items of the product feed, both RSS feeds, the structured data (also in a market).
- `/products` (read and write, one field alone, `null`, a text) and `/storefront/cart` with no market, in EUR and in yen.
- Import from an Excel file: a figure stored as 0.55000000000000004 or 7E-2, `L`, `gr`, `adet`, an amount of 0, empty cells.
- In the code only: duplicates, a variant added to a set, the assistant's change card, the cart that waits for a sign-in.

## What was left?
- Not tried: a live Merchant Center account, a printed label, a cart line of a buyer who pays no tax, a bundle priced as the sum of its products.

Test: `tests/import_products_marketplace_test.php`. Related: docs/memory/commerce/product-content-unit-price.md, docs/memory/commerce/unit-price-shop-window.md, docs/memory/commerce/unit-price-feeds.md
