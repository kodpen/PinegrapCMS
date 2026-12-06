---
name: marketplace-order-older-delivery
description: mp_import_order() skips a package copy whose placed_at is before the map row's remote_timestamp, so a retried webhook delivery never turns a package back (#14011)
---

## What does the "already here" branch of mp_import_order() do?
- A package whose map row exists (and is not a `failed` row it re-claims) gets the copy's `remote_status` written and the order moved on (`mp_order_apply_status()`); no second order.
- Each such write keeps `remote_timestamp = GREATEST(remote_timestamp, placed_at)`: the newest modification time applied.

## When is a copy skipped?
- When its `placed_at` (the feed's modification time) is before the row's `remote_timestamp` (`mp_order_delivery_is_older()`, pure, `tests/marketplace_orders_test.php`). Nothing is written: no status, no order change; the answer is `skipped`.
- The same moment is applied again, as an in-order pass does; a copy or a row with no time (0) is applied as before.

## Why?
- A webhook delivery that failed once is retried by the marketplace (Trendyol every 5 minutes). When the package was cancelled or shipped in between, the old Created copy wrote `remote_status = 'Created'` back while the order stayed cancelled; auto-accept then tried to accept it and Mark invoiced was offered again (#14011).
- `mp_order_cancellations_first()` only orders copies inside one batch; nothing compared across batches. The pull reads in modification order, so it is not affected.

## Which time is placed_at in each connector?
- The modification time in all six: Trendyol and n11 `lastModifiedDate`, eBay `lastModifiedDate`, Amazon `lastUpdatedTime`, Etsy `updated_timestamp`, TikTok Shop `update_time` (`marketplace-order-date.md`). Webhook and pull copies of Trendyol go through `mp_trendyol_package()`, so they share a scale.

## What is left?
- A `failed` row with no order is re-claimed by any copy, older or not, and takes that copy's time; "Try again" reads only those rows' `remote_timestamp`, so its cursor is unchanged.

Related: docs/memory/commerce/marketplace-order-import.md, docs/memory/commerce/marketplace-webhook-receiver.md
