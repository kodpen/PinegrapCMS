---
name: market-product-feed
description: The product feeds priced in a market (PR #12291): the "Prices in" field, market_id, the fixed or converted price, the cart's own sale price and its last day, the no_market build error
module: product_feeds
---

## How is a feed priced in a market?
- Settings › Ecommerce › Product Feeds, group Products, field "Prices in": "Base currency (CODE)" or an enabled market, "Name (CODE)" (`pg_product_feed_market_choices()`). Drawn only on a site with an enabled market; a save without the field keeps the stored choice.
- Kept as `market_id` (0 for base) in `config.product_feeds` (`pg_product_feed_settings_parse()`), no column. A posted id the card did not offer is 0 (`pg_product_feed_posted_market()`).
- One market for every format: the daily build reads the catalog once and writes all formats from the same items (`product-feed-streaming.md`).

## Which price goes in?
- The currency is the market's (`pg_product_feed_market_for()`: rate from `currencies.exchange_rate`, 1 for a market in the base currency).
- Price: the product's fixed price in the market (`market_prices`, read per chunk), else the base price at the rate rounded by the market's rule (`pg_market_price_minor()`), as the cart charges (`market-prices.md`).
- Sale price: what the cart charges with the best offer everybody gets, by the cart's own rule (`pg_market_product_price_for()`, `market-price-on-pages.md`): a percentage is taken off the market's price, an amount is converted at the rate and then taken off. Kept only above 0 and below the price.
- Which offer is the best is worked out in the market, so it can be another one than in the base currency; the sale's last day is that offer's.
- The daily build and the Merchant Center push price a product through one function (`pg_product_feed_priced()`), so the fetched file and the push name the same price and dates. The offers come from `pg_market_visitor_offers(false)`, kept by `get_discounted_product_prices(false)` for a job too: the feed's market is never the visitor's.
- A feed in no market keeps the base figures of `get_discounted_product_prices(false)`.
- A product whose base price is 0 is still skipped as `no_price`, even with a fixed price.

## What if the market cannot price?
- A chosen market that is no longer enabled, or whose currency has no rate above 0: the build fails with `no_market` ("The market the feeds are priced in is switched off or its currency has no exchange rate."), and the file built before keeps being served. Base prices are never published under the market's currency.

## What was wrong with the sale price?
- The base price's saving was converted and taken off the market's price, so a percentage missed on a fixed or a rounded price (#18974): base 100.10, rate 0.90, fixed 120.00, 20% off gave 101.98 in the feed and 96.00 in the cart. Google compares the feed with the page and the checkout, and turns such a product down.

## Does the feed's link open the page in the feed's market?
- Yes: every link names a country of the market (`?pg_country=DE`, `market-country-link.md`), so a reader anywhere, a price checker too, gets the feed's price and currency. A visitor who chose another country, or whose cart holds something, keeps their own. A feed in the base currency has plain links.
- The parameter is `pg_country`, never `country`: a shop's own list filter or form field may already read that name.
- The catalog RSS (`?rss=true`) always names the base price and sale price in the base currency, whatever the visitor's market.

## Tests?
- `tests/market_invoice_feed_test.php`, `tests/merchant_center_push_test.php`; the feed's other rules: `product-feeds.md`.
