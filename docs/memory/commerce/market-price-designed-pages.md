---
name: market-price-designed-pages
description: How the designed Catalog List and Catalog Item View print, sort and filter by the price the cart charges in the visitor's market, a product's fixed price first
module: widgets_catalog, market_prices
---

## Which price do the designed catalog pages show in a market?
- The one the cart charges (`market-price-on-pages.md`): the product's fixed price in the market, else the base price converted and rounded by the market's rule, then the offer or the member's agreed price. One price for the card, the variant picked, the group card's range, the bundle's saving, the cross-sell items, the sort and the price filter.
- The bare figures too (`__price`, `price_cents`, the variants handed to the script) are the market's there, not the base ones.
- A visitor in no market, and a site without markets, get the same HTML and the same queries as before.

## Which functions work it out (`includes/fn/widgets_catalog.php`)?
- `pg_market_products_shown($prices, $offers)`: `pg_product_price_shown()` for several products, their fixed prices read in one query.
- `_pg_catalog_visitor_price_sql()`: the price the sort and the filter compare. In a market it is `pg_market_price_sql()`, the SQL twin of `pg_market_product_price_for()`: change the rounding in one and change it in the other. A product with an offer or a member's price is named in it by id, as no column holds that price.
- `_pg_catalog_visitor_price_rate()`: 1 in a market, where the typed amount is already in the prices' currency; else the rate of the currency the visitor picked.
- A list of 100 products in a market: 93 statements before, 94 after; without a market 90 and 90.

## What happens when a variant is picked?
- `pg_civ_variants.js` draws the pick from the page's own rows, then asks the API (`get_product`), whose bare amounts are base ones. With `market_prices` in the page's data the script keeps the page's amounts and takes the rest of the answer.

## What keeps one market's price from a visitor of another?
- The page cache is kept per country: every price shown calls `pg_market_cache_note()`, and the sort and filter SQL calls it too, as a list may print no price. A country chosen in the list lives in the session, and a session is not served from the cache. The stored widget holds tokens, never a price.

## What about the catalog RSS and the Product carousel?
- The RSS (`?rss=true`) names the base price in the base currency, whatever the visitor's market (`market-product-feed.md`): a reader or a job fetches it, not a visitor.
- The Product carousel is the item view's picture gallery and prints no price; a row of products is a Catalog List.

## What was wrong?
- The widgets converted a base amount that named no product: base 100.10, rate 0.90, fixed 120.00, 20% off showed 90.09 and 72.07 and cost 96.00 (#18974). The list was sorted and filtered by the base price.

Related: market-price-on-pages.md, market-prices.md, market-site-prices.md, market-cart.md
