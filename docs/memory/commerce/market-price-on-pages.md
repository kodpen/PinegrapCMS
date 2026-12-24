---
name: market-price-on-pages
description: Which price a list, the search, a product page and a widget show for a product in a market: the cart's own, the fixed price first, the offer taken off it
module: markets_site, market_prices, market_cart
---

## Which price does a page show for a product in a market?
- The one the cart charges. The list price is the product's fixed price in the market (`market-prices.md`), else the base price converted at the day's rate and rounded by the market's rule. The rule never rounds a fixed price.
- An offer's percentage is taken off that list price; an offer's amount is converted at the bare rate, then taken off. A member's agreed price is converted at the bare rate and is not rounded by the rule.
- Which offer wins is worked out in the market's currency: an amount can beat a percentage on the base price and lose to it on the fixed one.
- A "from" price and a range compare the products' prices in the market, never their base prices.
- A visitor in no market sees the base price, or the currency they picked, as before.

## Which functions print it?
- `pg_product_price_shown($id, $base, $offer)` (`includes/fn/market_prices.php`): `list`, `price`, `market`. With `market` true the figures are in the market's currency: print them with `pg_shown_money()`, `pg_shown_money_text()` or `pg_shown_price_block()`, never with `pg_visitor_money()`, which converts a second time.
- `pg_product_price_output($id, …)` is `prepare_price_for_output()` for a product. `pg_price_range_shown(get_price_range(…))` gives a group's range, whose base keys stay in base.
- A list calls `pg_market_prices_read($ids)` first: one query for its fixed prices (a list of 100 products: 236 queries before, 237 after). A page of group cards reads them once per group.
- `get_discounted_product_prices()` keeps the offers it read in `pg_market_visitor_offers()`, on every site, whoever asks (a feed job is a visitor in no market); the array it returns stays in base.
- `pg_product_jsonld_price()` (`includes/fn/seo.php`) gives the structured data the market's price, its currency and the offer's end date.

## Which pages do not yet?
- The designed Catalog List (its price sort and filter too), Catalog Item View and Product carousel (`includes/fn/widgets_catalog.php`): they still print the base price converted. The catalog RSS names the base price in the base currency. A product feed gives the cart's price (`market-product-feed.md`).

## What does the reference price line show there?
- A product with a fixed price reads its own history in that market (`market-price-history.md`): the lowest price there once the window is covered, else the current one; a compare-at price is a base figure and is left out beside a fixed price. A converted product keeps its lowest price, converted.

## What was wrong?
- The pages converted a base amount that named no product, so a product with a fixed price showed the converted one while the cart charged the fixed one (#18974): base 100.10, rate 0.90, fixed 120.00 showed 90.09 and cost 120.00; with 20% off, 72.07 against 96.00.

## What stays with an amount that belongs to no product?
- `pg_visitor_price()`, `pg_visitor_money()` and `prepare_price_for_output()` still take a base amount and convert it: a gift card's credit, a threshold, a typed donation. An amount of a product never goes through them in a market.

Related: market-prices.md, market-site-prices.md, market-cart.md, market-product-feed.md
