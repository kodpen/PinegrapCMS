---
name: offer-prices-look
description: The general job looks every tick at what the open offers charge and tells the price history, Google, the product feeds and stored pages when it changed: a sale of an hour, a switch by hand
module: offer_prices_look
---

## What does the look do?
- `pg_offer_prices_look_run()` (`includes/fn/offer_prices_look.php`), part `offer_prices_look` of `job.php`, right before the price history's pass. It compares `get_discounted_product_prices(false)` (a visitor with no account, code or cart) and each offer's last day with the tick before.
- On a difference: `pg_page_cache_bump()`; the changed products queued for Google Merchant Center (`pg_merchant_requeue_products()`); the history's pass made due from the first product, in the same tick; `product_feed_job` made due.
- The feeds are built at most every 600 s (`PG_OFFER_PRICES_FEED_GAP`) and never beside a running build; what could not be told stays owed in the marker.
- Marker `data/temp/offer_prices_look.json` (`prices`, `history`, `feed`). A lost file costs one more telling. A tick with no change writes nothing.

## Why?
- Offers run by whole days, so a sale of one hour is switched on and off by hand, by the API or by a scheduled action, and writes no product.
- Before, the history looked once an hour: a sale between two passes left no row, and the next sale's "Lowest price of the last 30 days" was higher than what had been charged. Google and the feeds heard once a day: no sale price in the hour, or one that stayed until the next day.

## What does it not cover?
- A sale shorter than the time between two ticks; offers with a code or a cart condition (they are no public price); a CDN's copies, which end with `PAGE_CACHE_TTL`.
- A run with a signed-in user, or while the base currency moves, leaves the look to the next tick.

Tests: `tests/offer_prices_look_test.php`.

Related: docs/memory/commerce/product-price-history-offers.md, docs/memory/commerce/merchant-center-push.md, docs/memory/commerce/product-feed-serving.md, docs/memory/platform/page-cache-invalidation.md
