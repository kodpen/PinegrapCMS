---
name: unit-price-shop-window
description: The price per kilo, litre, metre or piece beside a shop window price: where it stands, which variant a group card speaks for, the functions and script keys, what it costs
module: unit_price, tax_note, market_prices, classic_catalog
---

## Where does a visitor read it?
- Under the price of the product page (designed and classic, following the chosen variant), a list, both searches, Favourites, products bought together and the order form, before "Tax included": "$359.60 / kg" (#19491, PR #22665). Before, a stored content was shown nowhere.
- A product list bound to `__related_price` writes it in brackets: "$89.90 ($359.60 / kg) Tax included". A drop-down's options stay without it: they are plain text.
- It belongs to the price paid (offer, price list, market, picked currency), never to a struck or reference price.

## Which variant does a group's card speak for?
- The one whose price is the lowest shown. Two at that price with different unit prices: no line. The same unit price: the line. A variant without one at that price counts as different.
- Only a variant set (`display_type` `select`) has a line; a browse group mixes goods and has none.

## Which function does a new place call?
- `pg_unit_price_html($product_id, $minor)`: the finished line (`<small class="pg-unit-price">`), or `''`. `$minor` is the price of `pg_product_price_shown()`; outside a market it is converted here.
- `pg_unit_price_of($product_id, $minor)`: the same as text for HTML, "$359.60 / kg" or `''`; `pg_unit_price_markup($text)` wraps it.
- `pg_unit_price_written($shown_minor, $product)`: for a price already in the shown currency, as an order's (`pg_order_display()`); `$product` is a row with `content_amount`, `content_unit`, `gift_card`, `selection_type`.
- `pg_unit_price_products($ids)`: id => that row, for the products with a content; one query for the ids not asked before.
- `pg_unit_price_lowest($lowest, $price, $text)`: walks a set to its cheapest variant, `array('price', 'text')`; start with `null`.
- `get_price_range()` answers `unit_price` (that pair or `null`); `pg_tax_note_range_box($box, $range, $display_type)` writes line and tax note into a range's box.
- `pg_product_price_output(..., 'html')` and `get_price_info()` already carry the line: never add a second one beside them; a design that places `__unit_price` takes it out (`unit-price-cart-line.md`). Their `plain_text` form has none.

## What does a script get?
- Finished markup, so nothing is rounded in the browser: `unit_price_note` in `pg_market_js_products()` (`frontend.src.js` and its hand-kept twin `frontend.min.js`); in the designed page's variants it is the start of `price_tax_note` (`pg_civ_variants.js`).

## What does it cost?
- One query a list, when `pg_market_prices_read($products)` runs before the first price. `pg_catalog_items_read()` calls it for the classic lists and searches, both order forms call it themselves.
- Sandbox, PHP 8.6, 120 products on a classic page, before and after: 138 and 139 queries. With "Tax included" on 266 and 148: that note had read a query a product there.
- 100 variant sets, designed: 101 and 102 queries, 44 and 45 ms CPU, 185 and 199 KB.

## Is it safe in the page cache and in other languages?
- Yes, as the price is: a market's visitor is not served the kept copy, `/en/` has its own ("$2.40 / piece").

Tests: `tests/unit_price_shop_window_test.php`, `tests/catalog_pages_read_once_test.php`.

Related: docs/memory/commerce/product-content-unit-price.md, docs/memory/commerce/product-content-screen.md, docs/memory/commerce/prices-with-tax-window.md, docs/memory/commerce/catalog-pages-query-count.md
