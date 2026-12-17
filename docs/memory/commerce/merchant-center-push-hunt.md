---
name: merchant-center-push-hunt
description: Bug hunt of the Google Merchant Center per-product push (2026-12-17): back orders pushed as out of stock and account refusals written per product fixed; what read clean; what is left
module: merchant_center_push
---

## What was fixed?
- A product taking back orders (or on pre-order, which sets back order) at zero stock was pushed as `OUT_OF_STOCK`: `products.out_of_stock` is set at zero stock whether or not back orders are taken, and `pg_merchant_push_item()` forced out of stock on the flag. The pushed value wins over the feed, which keeps it in stock, so the ads stopped. The flag now counts only without back orders.
- A 403 or 404 from `productInputs:insert` (access lost, update source deleted in Merchant Center) was `refused` per product: every queued product failed with the same error on its mapping row, and each batch spent the time budget on calls. Now verdict `account`: a batch error, not retried, with a line telling to register the feed again (`merchant-center-push.md`).

## What read clean?
- Prices: minor units to `amountMicros` by appending four zeros (`pg_merchant_amount()`), the same two-decimal rule as the feed's `pg_product_feed_money()`; offer price only when lower; market prices through `pg_product_feed_market_prices()`.
- An ended offer: the daily requeue pushes without `salePrice`, and an insert replaces the product's input in the source.
- Token renewal (`pg_connect_api()`; 401 is retried), 429 waits 60 s, the 15 s budget defers the rest.
- A deleted product is refused on its own; a product leaving the feed loses its mapping at the daily refresh; unlinking removes the source, row, mapping and queue.
- Required fields (GTIN, brand) are not pushed: the supplement carries only price, sale price and availability, so a missing one never fails a batch.
- `listing_status` key, label and 404 handling; the product card's texts are in `lang()`.

## What was left?
- "Send to Merchant Center" calls `mp_enqueue()`, which queues the product for every active marketplace account it is mapped on, not only Merchant Center: harmless (a fresh push), not changed.
- Pre-order is offered as in stock with no `availabilityDate`, the same as the feed; Google's `preorder` value would be a feature for feed and push together.
- A sale that ends during the day stays in Merchant Center until the daily requeue (no `salePriceEffectiveDate` is sent).
- Variants are separate products in the push; item groups come only from the feed (feed hunt: `product-feeds-hunt.md`).

Related: docs/memory/commerce/merchant-center-push.md, docs/memory/commerce/product-feeds-hunt.md
