---
name: one-day-sale-hunt
description: Bug hunt of a shop's one-day sale (2026-12-23, #18939): offer, code, gift, page schedule and SMS from the week before to a later sale; what was fixed, what read clean, what was left
module: cart_ended_notices
---

## What was walked?
- A sandbox with its clock moved (site in Istanbul, server in UTC): 300 variants in 100 sets, base USD and a market in EUR, a 20% offer on 40 products for one day, a members' code, a gift from a total, a landing page and an SMS on a schedule; classic pages and the Market template.
- A price for a day is an offer: no product has a dated price (`data/start-and-end-times-hunt.md`), and no block counts down (`designer/designer-block-motion.md`).

## What was fixed?
- Catalog listing: the price filter and "Price: Low to High" read the list price while the cards show the offer's. A bag sold at 47.50 was missing under "at most 50" and stood among those at 95. Both read `pg_catalog_listing_price_sql()`, the feed too.
- Catalog listing: a category's card gave one discounted product's old price beside the range of all its products. `pg_catalog_group_card_price()` gives one only when every product cost the same before and costs the same now.
- Offer editor: an offer on a group reaches the products placed in that group itself (`pg_offer_group_products()`). A category of variant sets has none: nothing was discounted while the summary read "off everything in" it. The row now counts the products reached and those in the groups under it (`_pg_offer_group_reach()`).
- Cart: a price corrected while an offer lowers the line was not told. The list price last seen is kept in the session and compared (`pg_cart_list_prices_look()`), but not across another market, currency, rate or account.

## What read clean (tried)?
- Prices, struck prices, `priceValidUntil` turn at the site's midnight on the list, the product page and in the cart; the gift comes and goes with its total.
- A cart filled at 23:50 and opened at 00:10 pays the full price. The receipt and View Order keep the sale's prices.
- The page goes up at 09:00 and comes down at midnight, the SMS is queued at 09:05, all in the site's zone.
- The price history gets the sale's start and end; a sale a week later names the one-day price as the lowest of 30 days.
- The classic cart says that a members' code is valid but its requirements are not met.

## What was left?
- Whether an offer on a group reaches the groups under it: #18975.
- What an offer brought, in Order Reports: #18977.
- A fixed market price is charged by the cart and printed nowhere before it: #18974.
- The designed cart says "applied" of a code that gives nothing: #18973.
- Product feeds follow at their daily build: a sale of one day reaches Google when that day's build runs.

## What was not walked?
- The campaign e-mail (its files were held), a second site language, a payment service, the last piece sold during the day (`sold-out-and-back-hunt.md`), a feed built during the sale, the page cache over midnight (`data/begins-and-ends-on-a-day-hunt.md`): the test pages were not cacheable.

Tests: `tests/catalog_listing_sort_test.php`, `catalog_group_price_test.php`, `offer_screens_test.php`, `cart_ended_notices_test.php`.
