---
name: tiktok-shop-stock-price
description: TikTok Shop stock and price through the queue: SKU ids looked up by seller SKU, Update Inventory and Update Price one product a call, paced by 429 and Retry-After
module: tiktok_shop
---

## How do stock and price reach TikTok Shop?
- `mp_tiktok_shop_push_stock_price()` (`connectors/tiktok_shop.php`, entry `push_stock_price`), called by `mp_sync_send_batch()`. With the entry named, `mp_enqueue()` queues `stock_price` rows for TikTok Shop accounts.
- The map keeps no SKU id (and `remote_id` only once the audit approved), so the rows' codes are looked up first: Search Products with `seller_skus`, 100 a call, every page (`tiktok-shop-search-products.md`, `pg_tiktok_shop_sku_index()`). A failed look-up sends nothing and fails the batch (retryable when TikTok may get over it).
- Then per TikTok product: `POST /product/202309/products/{id}/inventory/update` and `POST /product/202309/products/{id}/prices/update`, each with all of that product's SKUs in the batch.

## What do the calls carry? (pure, `includes/fn/tiktok_shop.php`)
- Stock (account sends stock and the product tracks stock): `pg_tiktok_shop_inventory_body()`, the shop quantity at the account's warehouse, held to 0..999,999. No `sku_warehouse_stock_update_mode`: the default needs a warehouse the SKU already has, the one it was listed at. An untracked product sends no quantity.
- Price (account sends prices): `pg_tiktok_shop_price_body()`, `price` {amount, currency} from `pg_tiktok_shop_price()` of the row's `price_major` and today's rate (`mp_tiktok_shop_rate()`), as listings do (`tiktok-shop-listings.md`). No `sale_price` or `list_price`.
- Neither: the row is left out and closes as done.

## What does a product's status let through?
- `pg_tiktok_shop_update_scope()`: ACTIVATE stock and price; DRAFT, PENDING, FAILED, SELLER_DEACTIVATED stock only (Update Price takes a live product only); PLATFORM_DEACTIVATED, FREEZE nothing. A deleted or missing product is "not listed on TikTok Shop yet".
- Stock-only with a price wanted: the stock is sent and the row is refused with "its price is sent once TikTok Shop approves its product", so the channel price is not recorded as sent. Price only (untracked): refused with that reason, no call.

## What is refused?
- The whole batch: no shop or warehouse chosen, prices sent and no rate to the shop's currency, no connection.
- One row (`data['refused']`): no code, no price, the cases above, a SKU listed under Update Inventory's `data.errors` (code 0 answer; the warehouse's own reason from `extra_errors`, `pg_tiktok_shop_inventory_errors()`), another error answer refusing the call's SKUs with TikTok's code and message (e.g. 12052038 price locked by a promotion).

## How is it paced?
- TikTok publishes no fixed rate and sends no rate header (Rate limits page). `pg_tiktok_shop_pace()`: after an answer the next call waits a second (the low end TikTok suggests for standard writes); HTTP 429 or code 36009002 stops the batch for `Retry-After` (seconds or an HTTP date), else 60 s, capped at an hour. The signed call now asks for response headers.
- A product is the unit: throttled, no answer or a fault (`pg_tiktok_shop_retry()`) defers it and the rest (`data['deferred']`, `retry_after` as above, 30 s for a fault). Nothing pushed and nothing refused: the batch fails as retryable. Past `PG_TIKTOK_SHOP_PUSH_BUDGET` (20 s) the rest is deferred.

## What is not verified?
- Built in TT4 of `plans/sales-channels-global-steps.md` from Update Inventory, Update Price (202309) and Rate limits (December 2026); fixtures `tests/fixtures/tiktok_shop/inventory-update*.json`, `price-update.json`, `error-price-locked.json`, `products-search.json`; tests `tests/tiktok_shop_stock_price_test.php`.
- Open: whether some markets want `sale_price` on Update Price (its error list has "Missing 'sale price' value"); whether a quantity of 0 is taken as TikTok's page says. The first try is the owner's.
