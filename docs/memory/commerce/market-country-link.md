---
name: market-country-link
description: A link that names the country the page is priced for (?pg_country=DE): what a product feed in a market writes, how the page reads it, what wins over it, how a shop uses it in its own ads and e-mails
module: markets_site
---

## Which link opens a page in one country's price?
- Any page's address with `?pg_country=DE` opens it in the price of the market that holds the country, as if the visitor had chosen it in the country list. A product feed priced in a market writes its links so (`market-product-feed.md`); a shop can write it into its own ads and into an e-mail to customers in one country.
- The choice is kept for the visit (`pg_market_choose()`, shared with `update_market.php`), so the cart and the checkout go on in that price. Where the parcel goes still decides shipping and tax; the list can change the country as before.

## Why pg_country and not country?
- `country` is a site's own name already: a designed list's filter and a form field's prefill read it from the query (the Music template's tour filter). `pg_sw_url_param_name()` refuses names that start with `pg_`. The name is one constant, `PG_MARKET_LINK_PARAMETER` (`includes/fn/markets_site.php`).

## Which country does a feed's link name?
- `pg_market_link_country()`: the shop's own (the default country) when the market holds it, else the market's first by name, as the Markets screen lists them, so the site's software language can change it (Austria in English, Almanya in Turkish). The price is the same for every country of a market.

## What does the page accept, and what wins over it?
- `pg_market_link_read()`: two letters, either case, of a country an enabled market holds. An array, a longer value, a country in no market or in a switched off one is ignored without a word.
- A choice already made in the list ("Other countries" too, and a country an earlier link chose) and a cart that holds something win: the page stays as it is. Only GET and HEAD, never an entry point without a session (`PG_NO_SESSION`).

## Where does the parameter go after it is read?
- `pg_market_link_take()` (`init.php`, before the visitor's market is worked out) takes it out of `$_GET`, `$_REQUEST` and `REQUEST_URI`, so canonical, hreflang and the page's own links are those of the plain address. No redirect is made from it.
- `REQUEST_URL` keeps it, so a redirect to the main host or to a language's address carries it on. A link or form that writes `REQUEST_URL` out calls `pg_market_link_strip()`; the hidden return addresses of the classic product, cart and order pages still carry it, which changes nothing: by then the choice is made.
- The visitor statistics store the page's name, not its address.

## What does the page cache do with it?
- Such a request never stores or gets a kept copy: a value that counts puts a choice in the session (reason `session`), any other is `personal_market_link`. A visit from an ad is therefore not served from the cache.

## Which doors send a market's price with a link?
- The four product feed formats. The Merchant Center push sends a market's price and no link; the catalog RSS and Mailchimp send base prices with plain links; marketplaces get no shop link.

## What do the user docs say?
- Product feeds: a feed priced in a market opens its links in that market's country. Markets: add `?pg_country=DE` (`&pg_country=DE` after another `?`) to any page's address in an ad or e-mail, the whole name: `?country=` belongs to a page's own filters. It needs an enabled market with that country and does not change a choice or a filled cart.

## Tests?
- `tests/market_country_link_test.php`; the structured data: `market_visitor_price_test.php`.

Related: market-site-prices.md, market-product-feed.md
