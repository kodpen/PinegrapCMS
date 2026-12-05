---
name: bug-hunt-areas-marketplace-orders-in
description: Bug hunt of the marketplace order import (orders.php, the order part of sync.php, 2026-12-05): three faults fixed in #13587, the order date opened as #13586, what read clean
---

## Which area was it?
- `includes/api/outbound/orders.php` (whole) and the order part of `includes/api/outbound/sync.php` (`mp_sync_orders()` to `mp_sync_approvable()`), with `tests/marketplace_orders_test.php`, `marketplace_order_totals_test.php`, `marketplace_trendyol_shipping_test.php`.
- Read only, as far as the import calls them: `process_order_cancellation()`, `pg_shipment_record()`, `pg_bundle_take_stock()`, `pg_order_charged_for()`, `invoice_push.php`, the connectors' package shape.

## What was fixed? (#13587)
- Auto-accept wrote a failure worth repeating (outage, rate limit) on the map row like a refusal: the package left acceptance and the own-carrier shipment report for good. `mp_sync_refusal_kept()`.
- Trendyol's cargo number arrives with a Created package; the import announced `order.shipped` and the ERP's `order_shipped` invoice at once. Now on the first poll that sees it shipped (`mp_order_tracking_announced()`, `commerce/marketplace-order-status-sync.md`). An order imported before the fix and still open is announced once more when it ships.
- Auto-accept left the row Created until the next pull, so the same pull's ERP invoice never pushed Invoiced. Both accept paths write `mp_sync_accepted_sql()`.

## What became an issue?
- #13586: every connector's `placed_at` is the feed's modification time, and `mp_order_write()` dates the order by it; a package first imported after it moved on is dated wrong. The fix touches six connectors.

## What read clean?
- The claim (unique key, `db_q()` and 1062, the failed-row re-claim, the half-written `importing` row), cancelled at first sight, cancellations first and newest copy, the cancel's `'success'`/`'already'`, the totals and line tax, matching (exact, case-blind single, barcode, sku, code, `INSERT IGNORE`), relay addresses, the order number lock, the stock take with bundles and locations, the cursor's compare-and-set, the shipment report's pages and calls.

## What is left?
- A webhook-imported package re-claimed after a day is not auto-accepted (`mp_sync_approve_pending()` reads one day of `imported_timestamp`); the pull accepts it when it reads it.
- The `'shipped'` branch of `mp_order_cancel()` is unreachable (`$is_admin` true skips the guard); stock is always put back by decision, so no fault.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/marketplace-order-import.md
