---
name: marketplace-order-import
description: Rules for importing marketplace orders (includes/api/outbound/orders.php): package as unit, map row first, side effects excluded, product matching, unmatched lines and their retry, relay emails.
---

## What is the unit of import?
- The unit is the PACKAGE: `marketplace_order_map` is UNIQUE on `(account_id, remote_package_id)`. Keyed on the order number, an order's second package would be a duplicate.

## In what order is the map row written?
- The map row is written BEFORE the order. No transaction: on a retry it alone stops a second order.
- a half-finished import = an `importing` row with `order_id` 0.
- An `imported` row whose `order_id` is 0 = a package already cancelled when first seen; no order is written for it (`marketplace-order-status-sync.md`).

## Which checkout side effects are used?
- Not the checkout's. Wanted: stock decrement, `pg_marketplace_product_changed()`, `create_notification('new_order')`, the pre-order day ([[preorder-line-other-doors]]).
- Deliberately left out (header of `includes/api/outbound/orders.php`): the receipt e-mail (the marketplace sent one), auto-registration, reward points, gift card issuance, e-mail campaigns, offers (they would re-price the sale against rules the marketplace never knew) and payment.
- `process_order_cancellation()` is not used for import either: it attempts a refund on an order that never passed the gateway.

## What happens with unmatched or code-matched lines?
- One unmatched line makes the WHOLE order rejected: an order missing a line shows an incomplete shipment and decrements stock from the wrong product.
- Match order (`mp_order_match_product()`): mapping (`remote_code`, bytes; case-blind if one alone: `mp_order_single_match()`); `product_barcodes.barcode = code` for a barcode-keyed provider (Trendyol); `products.name = sku` (Trendyol `stockCode`); `products.name = code` (n11).
- A product matched without a mapping is mapped then under `code`, or its stock change never enters the queue. `INSERT IGNORE`: one already mapped under another code (a second barcode) keeps its row; a plain INSERT would end the job on the duplicate key (PR #1452).

## How do packages arrive?
- By the job's pull and by `marketplace_webhook.php` (`marketplace-webhook-receiver.md`), both through `mp_import_order()`; an older copy is skipped (`marketplace-order-older-delivery.md`). The receiver accepts nothing; `mp_sync_approve_pending()` does on the next pull, so turning auto-accept on also accepts the last day's still-`Created` packages, n11's too (PR #1453).

## How is a refused package tried again?
- A `failed` row with `order_id` 0 (refused before any order was written) is re-claimed when the feed hands the package back: one `UPDATE ... SET status='importing' WHERE status='failed' AND order_id=0`; only the pass that changed the row writes (`mp_import_claimed()`).
- An `importing` row with `order_id` 0 is not retried while it may be a write in progress; one that stopped is settled (`marketplace-import-stopped.md`).
- The package only comes back if its `lastModifiedDate` falls in the window, so the Imported orders card has "Try again" (`mp_action=retry_orders`, shown while such rows exist): it moves `last_order_pull` back to the oldest one's `remote_timestamp` (the fallback `imported_timestamp` minus 3 h), never forward. `remote_timestamp` is on the cursor's scale; a margin would import packages no pull read as new orders.
- The pull's cursor write is compare-and-set on the cursor it started from, so a Try again pressed during a pull survives (#1021).
- Symptom before the fix (#1021): after matching the product the package stayed "Failed" for ever; the import answered `skipped`.

## How are customers matched?
- Persons are NOT matched by relay email addresses (`mp_order_email_is_personal()`): marketplaces issue a relay address per order; matching on it would write every order to one customer. Trendyol: `pf+…@trendyolmail.com`.

Related: docs/memory/data/orders-table-write-traps.md, docs/memory/commerce/marketplace-import-stopped.md
