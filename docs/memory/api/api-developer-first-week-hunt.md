---
name: api-developer-first-week-hunt
description: Bug hunt of a newcomer's first week with the site API (warehouse client written from the reference alone): paging, bulk stock and prices, orders, shipments, webhooks, retries, limits, errors
---

## What was walked?
- A client written from the API's own pages, run on a sandbox with 3,000 articles: page walk while products are added and deleted, stock and prices in batches, `POST /orders`, new orders, shipment with a tracking number, webhooks (the queue rows, not a real delivery), a repeated request, 429, 422, 409, 412.

## What did the hunt fix (PR #19110)?
- Two Idempotency-Keys that differ only in case or accents were one key to the column: the second order was answered 201 with the first one's record and never made. `api_idempotency_column_key()` (`includes/api/idempotency_key.php`, called in `bootstrap.php`) keeps a key of `a-z0-9_-` as sent, any other as its SHA-256.
- Counter sales completed at once oversold: twelve `POST /orders` for the last 3 units made 6 sales. Check and take of the stock now share one lock, at the till too (`api-orders-create.md`).
- A batch stock item with `id: "500-BLK"` or `501.9` wrote product 500 or 501 and answered `ok`: now `invalid` (`api_inventory_item_target()`). An `sku` that is no product id is named as such.
- A stock level sent again as it stands announced `inventory.changed`, moved `updated_at` and queued the marketplaces, for every product of a nightly push. `api_inventory_stamp_sql()` leaves the row alone now, for supplier feeds too (`api-webhook-stock-events.md`).
- The batch stock answer had the barcode in `sku` and `''` for a product sent by id. `barcode` is a field of its own now and `sku` is the id; an item sent by barcode keeps it in `sku` too, for clients that match on it.
- `updated_since=…+03:00` with the `+` not escaped was 422, since it arrives as a space: read as the zone now (`api-datetime-end-bound.md`).
- JSON sent without a JSON content type (`curl -d`) was refused as an unknown field named after the whole body: now 400 `invalid_json` naming the header (`api_json_body_untyped()`, `includes/api/router.php`).

## What read clean?
- The page walk: no row skipped; a product changed meanwhile comes once more at the end. Parallel adjusts, parallel creates of one name, overlapping retries under one key.
- Rate limit headers, `Retry-After`, 304, 412, dry runs; the shipment call repeated (one `order.shipped`); a price sent again as it stands announces nothing.
- `tools/check_api_answers.php`: 131 routes, no difference.

## What was left?
- #19202 (fourteen sentences and examples of the reference) and #19203 (the price batch cast an id): PR #19698, `api-openapi-explains.md`, `api-item-ids-whole.md`.
- #19204 (an unknown field inside a list item) and #19205 (one subscription made twice): `api-unread-list-fields.md`, `api-webhook-subscription-limit.md`.
- Run since (`api-walks-left-untried-hunt.md`): webhooks to a receiver, and a 500 after the order was written, whose retry sold twice (fixed, PR #22893).
- Not tried: the application's panel screens, IIS, marketplace orders (read in the code).

Related: docs/memory/api/api-orders-create.md, docs/memory/api/api-idempotency-key.md, docs/memory/api/api-webhook-stock-events.md, docs/memory/api/webhook-delivery-hunt.md
