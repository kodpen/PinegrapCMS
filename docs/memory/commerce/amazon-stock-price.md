---
name: amazon-stock-price
description: Amazon stock and price through the queue: one patchListingsItem a SKU, DEFAULT quantity and the price with tax in the marketplace's currency, paced by x-amzn-RateLimit-Limit
module: amazon
---

## How do stock and price reach Amazon?
- `mp_amazon_push_stock_price()` (`connectors/amazon.php`, entry `push_stock_price`), called by `mp_sync_send_batch()`. With the entry named, `mp_enqueue()` queues `stock_price` rows for Amazon accounts.
- One `PATCH /listings/2021-08-01/items/{seller}/{sku}?marketplaceIds=…&includedData=issues` a SKU, the SKU the mapping's `remote_code`. No bulk feed (`marketplace-amazon.md`).

## What does the patch carry? (`pg_amazon_stock_price_patch()`, pure)
- `productType` PRODUCT (offer attributes only, so the listing's own type is not read) and `replace` patches.
- Stock (account sends stock and the product tracks stock): `fulfillment_availability` channel DEFAULT with the shop quantity, never below 0. Stock Amazon holds itself (FBA) is never sent. An untracked product sends no quantity.
- Price (account sends prices): `purchasable_offer` with the marketplace's currency and `our_price[0].schedule[0].value_with_tax`, `pg_amazon_offer_price()` of the row's `price_major` and today's rate (`mp_amazon_rate()`), as the offer's.
- Neither: the SKU is left out and its row closes as done.

## What is refused?
- The whole batch: no marketplace, a seller id of the wrong shape, prices sent and no rate to the marketplace's currency.
- One SKU (`data['refused']`, on its mapping): no SKU or over 40 ("not listed on Amazon yet"), no price, 404 (not listed yet), a status not ACCEPTED or an ERROR issue (`pg_amazon_submission_verdict()`), another error answer with Amazon's message.

## How is it paced?
- `pg_amazon_request()` asks for the answer's headers. `pg_amazon_pace()`: `x-amzn-ratelimit-limit` (calls a second) spaces the next call by its inverse, a fifth of a second without the header; a limit slower than a call every two seconds stops the batch that long; a 429 stops it for `retry-after`, else 60 s.
- Stopped, no answer, no connection or token (-1, `pg_amazon_waits()`) or 5xx: that SKU and the rest are deferred (`data['deferred']`, `retry_after` as above, 30 s for a fault). Nothing pushed and nothing refused: the batch fails as retryable. Past `PG_AMAZON_PUSH_BUDGET` (20 s) the rest is deferred.

## What is not verified?
- Built in AZ5 (`marketplace-amazon.md`) from Amazon's documentation; fixtures `listing-accepted.json`, `listing-preview-invalid.json`, `quota-exceeded.json`; tests `tests/amazon_stock_price_test.php`. Whether patchListingsItem takes productType PRODUCT on every marketplace, and whether replacing `purchasable_offer` keeps a minimum price set in Seller Central, show on the owner's first try.
