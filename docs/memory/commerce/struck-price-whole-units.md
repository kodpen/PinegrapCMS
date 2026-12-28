---
name: struck-price-whole-units
description: In a currency without decimals (yen) every "was" price the shop's pages and mails print is a whole unit: a placed order's struck price, the reference price, a set's saving (#21282)
module: order_page_facts, price_history, widgets_catalog, collections, widgets_entity_fields
---

## Which "was" prices are rounded, and where?
- A placed order's struck price (receipt page, its plain text and mail, My Account, the designed order): `pg_order_line_original_from()`. It is not struck when it is then no higher than the line.
- The reference price ("Regular price", "Lowest price of the last 30 days"): `pg_price_reference_as_charged()`, called by `pg_price_reference_page()` outside a market. A compare-at price no higher than the price shown is left out after the rounding; a lowest price is always told.
- "You save" of a set: `_pg_catalog_bundle_values()` takes each part's price as the cart charges it.
- The price of a product named in a collection or an event: `pg_coll_ref_product_fields()`, `pg_sw_entity_value()`.
- Cards, product page, cart and checkout were right: `pg_product_price_shown()`, `pg_market_cart_line_list()`.

## Why was it wrong?
- The price history and `products.price` may hold a fraction (a set summed from its parts less 10% is 6,749.10; the API stores what it is sent). The line was charged ¥5,399 and the receipt struck ¥6,749.10 beside it.

## What keeps its fraction?
- An order whose line was itself charged at a fraction, before whole units were kept: both figures stay as they were.
- In a market, a reference price in the base currency is converted from the unrounded figure.
- The panel, the API's `compare_at_price` and what is stored (`whole-unit-currency-printing.md`).

## And a currency with three decimals?
- Nothing is rounded: a dinar shop prints KD6,749.100 beside KD5,399.280.

Test: `tests/struck_price_whole_units_test.php`.

Related: docs/memory/commerce/own-currency-whole-units.md, docs/memory/commerce/classic-order-page-kept-facts.md, docs/memory/commerce/product-reference-price.md
