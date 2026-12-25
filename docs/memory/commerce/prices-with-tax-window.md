---
name: prices-with-tax-window
description: "Prices include tax" (plan shop-prices-with-tax) in the shop window: which places write "Tax included" beside a price, what feeds and structured data send, what the panel and the API say
module: tax_note
---

## Where does the shop say that a price includes its tax?
- "Tax included" stands after a price of the product page, a list, a group's range, Favourites, the order form, the classic search and the unit price of a cart line, when the shop's prices hold their tax (PR #20512). Before, a shop that states prices with tax said so nowhere.
- `includes/fn/tax_note.php` writes it: `pg_tax_note_html($ids)` for products, `pg_tax_note_range_html($range)` and `pg_tax_note_range_box()` for `get_price_range()` (its key `holds_tax`), `pg_tax_note_cart_html()` for a cart line. `pg_product_price_output()` in `html` adds it itself; `plain_text` (a pick list) never has it.
- The designed pages carry it inside `__price_formatted`, `__price_range`, `__price_block_html` and `__item_price`, so a published design needs no change. In "Products bought together" and the cart's list part the price is plain text, and the words are part of that text.

## Which price gets no note?
- A product that holds no tax: not taxable, a rate or class of 0, a donation; any product of a shop with Tax off or with no rate for its own country. A group gets it when one of its products holds a tax.
- A cart line follows the order's mark, not the setting, and the line of a buyer who pays no tax has none: its price is without the tax.

## What does it cost a page?
- One read of the setting a request (`pg_tax_note_setting()`, kept for the request: for words only, never to price a cart), and with it on one query for a list's products: `pg_market_prices_read()` reads both. A new list calls that first, or each price costs a query.

## What must a script that draws a price do?
- Take the note from the server: `price_tax_note` in the `get_product` answer (`pg_civ_variants.js`), `tax_note` on the products of the classic attribute script (`pg_market_js_products()`, `frontend.src.js` and its hand-kept twin `frontend.min.js`).
- Its size is `max(.8125rem, 13px)`: classic themes set the root at 10 px, where rem alone drew it at 8 px.

## What do feeds and structured data send?
- The stored price, unchanged by the setting: `product_feeds.php` and `seo.php` do not know the note.

## What do the panel and the API say?
- "Unit Price (with tax)" on Edit Product and "Price (with tax)" in the products list, its quick edit and a change card: `pg_typed_price_label()`.
- `prices_include_tax`: on a product the shop's setting (boolean), on an order the rule it was placed by (null on a database without the column). True on an order: the lines' prices and `totals.subtotal` hold the tax, and `totals.tax` is part of `totals.total`. The MCP tools read the same schema.

## What was left out?
- The price of a product group in the Search widget (`_pg_sw_search_group_price()` in `fn/widgets.php`): append `pg_tax_note_range_html($range)`. A product's price there has the note.
- The answer of `POST /orders` (`api/resources/orders_create.php`), the order preview and the papers: PT3 and PT4.

Related: docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/prices-with-tax-cart.md
