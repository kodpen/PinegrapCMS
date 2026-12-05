---
name: merchant-center-push
description: Per-product push to Google Merchant Center on the outbound marketplace layer (#4389, #4423): managed provider, mapping from the feed, queue, supplemental source
module: merchant_center_push
---

## Why the marketplace layer and not a table of its own? (#4389)
- Architect (2026-11-01): the outbound layer (`marketplace-outbound-layer.md`) already has accounts, a mapping row per product, a leased queue with backoff and `pg_marketplace_product_changed()` at every stock or price writer; a table of its own would copy them, columns on `products` widen the hot table.
- The credentials JSON of `marketplace_accounts` is opaque per provider: `{connection_id, account, country}` points at the connected Google account (purpose `merchant_center`); `pg_connect_api()` renews the token.

## How is the account row made? (#4423)
- `mp_providers()['merchant_center']`: no `fields`, `'managed' => true`, asked with `mp_provider_is_managed()`. `pg_merchant_register()` calls `pg_merchant_account_write()` once the feed and the supplemental source are registered: the row is inserted `active` with push_stock / push_price on and pull_orders off, or updated; a different Merchant Center account than the row's clears its mapping and queue first. "Stop using this account" calls `pg_merchant_account_remove()` (row, mapping, queue).
- Marketplaces screen: not in "add account"; its drawer links `connections.php?service=merchant_center` instead of credentials and Remove (a posted delete is refused). Name, pause and the two push switches stay editable.

## Which products are mapped?
- `pg_merchant_map_refresh()`: one row per product `pg_product_feed_products()` yields and `pg_product_feed_google_row()` accepts; `remote_code` = product id (the feed's offerId). Run on account write and by `product_feed_job.php` daily; a failed catalogue read changes nothing; a product that left the feed loses its row and queue rows.

## How is a change sent?
- Connector `connectors/merchant_center.php`: `push_stock_price` posts `productInputs:insert?dataSource=<supplement>` one product at a time with the feed's values (`pg_merchant_push_item()`: stored price, offer price only when lower, feed availability; switched off or flagged out of stock = out of stock), only the attributes the account's switches allow (`pg_merchant_push_input()`). Not `mp_product_row()`'s tax-inclusive price: Google holds the feed's.
- A feed priced in a market is pushed in its currency with the feed's figure (`pg_product_feed_market_prices()`, fixed market price first); before (2026-12-04) the base price went in the base currency.
- The daily feed job queues every product pushed before at priority 9 (`pg_merchant_requeue_pushed()`): an ended offer writes no product row, and the supplement wins over the fetch.
- No task id: the batch answers `pushed` (`last_pushed` written), `refused` (4xx but 401/408/429, `pg_merchant_push_verdict()`) and `deferred` (after a failure or the 15 s `PG_MERCHANT_PUSH_BUDGET`), put back after `retry_after` (60 s on 429, else 30 s) with no attempt counted. A failure on the first product is a retryable batch error.
- `listing_status`: `products.get` on `{lang}~{country}~{offerId}`; disapproving issues = `rejected` (row in error, not pushed, read again until approved), found = `approved` with the key as `remote_id`, 404 = unknown (`pg_merchant_listing_state()`). Approved rows are not read again; the card's account issues cover them.

## What does the product screen do?
- A "Google Merchant Center" card in edit mode once an account row exists (`pg_merchant_product_card()`): last push time, queued, last error, or "not in the Google feed". "Send to Merchant Center" posts a form drawn outside the product form; `edit_product.php` calls `pg_merchant_product_push()` = `mp_enqueue($id, 'stock_price', 1)`, no network call, and saves nothing else.

## What is not verified?
- Tests: `tests/merchant_center_push_test.php`. Live calls need a Merchant Center account; not run.

Related: docs/memory/commerce/merchant-center.md, docs/memory/commerce/marketplace-outbound-layer.md
