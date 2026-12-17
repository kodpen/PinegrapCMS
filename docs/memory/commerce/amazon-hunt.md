---
name: amazon-hunt
description: Bug hunt of the Amazon marketplace (2026-12-17): what was fixed (no-token batches, yen rounding, type name check), what read clean, what was left
module: amazon
---

## What was fixed?
- Stock and price: a call answered with status -1 (no Amazon connection for the region, or LWA gave no access token) refused every SKU of the batch with "Connect an Amazon account on Connections first."; each row closed as failed and the change was lost until the product changed again. Now `pg_amazon_waits()` (retry, or -1) defers the rest and the batch fails as retryable, 30 s.
- Listings: the same -1 on the preview or the submission was the item's verdict; now the article goes back to the queue. `mp_amazon_ship_package()` already waited on -1 and uses the same helper.
- Yen: `pg_amazon_offer_price()` rounded to the hundredth and then to the yen, so 12.495 yen became 13. A currency without decimals is now rounded once from the exact product; both roundings take a 6-digit guard against float noise.
- `pg_amazon_product_type_valid()` took a name with a trailing line break (`$` without `/D`); the name goes into the definitions path unencoded.
- Tests: `tests/amazon_stock_price_test.php`, `amazon_listings_test.php`, `amazon_test.php`.

## What read clean?
- Order pull and resume (`amazon-order-pull-resume.md`): cursor moves only on the last page; 429 keeps the state; a resumed pass that reads nothing keeps its token time; the importer's unique key stops a second import.
- Order money: `pg_amazon_minor()` rounds before its cast; amounts are hundredths for every currency, the yen too (`pg_currency_minor_step()`); discounts and shipping discounts kept apart.
- Privacy: the rule's SQL, the package keeps only delivery fields; `lines_json` holds no buyer data.
- Connection test, product types, catalogue matching by GTIN-14, pacing by `x-amzn-ratelimit-limit`.

## What was left?
- A catalogue search answered with -1 still fails the article without retry: the error is shown on its row and the next send tries again.
- The offer is created with the site price (`mp_listing_items()`), the stock and price queue sends the channel price: shared by every marketplace, not Amazon's.
