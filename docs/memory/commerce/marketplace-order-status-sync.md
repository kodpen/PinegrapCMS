---
name: marketplace-order-status-sync
description: Marketplace package status rules: first sight, fill-only dates, tracking once, cancel without refund or customer e-mail, stock restore, cancellations first, auto-accept only Created.
---

## How are status/shipping/cancel updates applied? (`mp_order_apply_status()`)
- The feed is read by modification time, so a moved package comes back; the only chance to update it.
- Dates are only FILLED, not moved.
- The tracking number is written once (`shipping_tracking_numbers` has no unique key).
- The number is recorded at any stage (Trendyol hands its cargo number with a Created package, for the label), but `order.shipped` and the ERP's `order_shipped` invoice wait for a shipped or delivered stage (`mp_order_tracking_announced()`): a number new on that poll, or one recorded while open whose address has no ship date yet. Before (#13587) both fired at its import.

## What if a package is not open the first time it is seen? (`mp_import_order()`)
- Cancelled (n11 `Cancelled`/`UnSupplied`, Trendyol also `UnPacked`) at first sight: NO order is written and stock is not touched. The map row is kept as `imported` with `order_id` 0 and a note in `last_error`, so the package is never imported later.
- Shipped/delivered at first sight: the order is written, then `mp_order_apply_status()` runs in the same pass (tracking, dates); the feed may never hand the package back. As on a re-poll, this queues `order.shipped`/`order.delivered` once and the dates are today's, not the marketplace's.
- An accepted package's map row reads `Picking` at once, whichever pass accepted it (`mp_sync_accepted_sql()`, a row moved on meanwhile keeps its status), so the same pull's ERP invoice pushes Invoiced (#13587). A failure the connector marks `retry` writes no `last_error` (`mp_sync_refusal_kept()`): the error took the package out of acceptance and the shipment report for good.
- Auto-accept (`mp_sync_approve()`) only runs for an `open` package whose `remote_status` is exactly `Created` (`mp_sync_approvable()`), the word n11 and Trendyol both use for the one state Picking moves on from. A package already `Picking`/`Invoiced` (accepted by hand in their panel) is refused when sent Picking again, (PR #1452).
- Symptom before the fix (#1015): a cancelled package was imported as a `complete` order, stock came off and the cancel was never applied; auto-accept sent Picking for it.

## How is a cancellation handled?
- Cancel with `process_order_cancellation(..., $attempt_refund = false)`: the gateway never took the money.
- Stock IS restored here. `process_order_cancellation()` never does this anywhere else, and for in-store cancellation that was deliberately left unchanged.
- Stock comes back and `marketplace.order.cancelled` is announced only on `'success'`, never `'ok'` (`mp_order_cancel_returns_stock()`). `'already'` is a cancel that landed between the status read and the call: the webhook and the job's pull applying the same package at once (the other pass gave the stock back), or the shop's own cancel (which gives none back). Before, `'already'` gave the stock back too, counting the goods twice.
- No customer cancellation e-mail for a marketplace order (`orders.type` `marketplace`, `pg_order_cancellation_mails_customer()`): the marketplace tells its buyer, the address is its relay, and a Trendyol split cancels the old order while nothing was cancelled for the buyer (PR #1459). The same holds when the panel cancels one.
- A pass, and a webhook delivery, applies its cancelled packages first, each package once in its newest copy (`mp_order_cancellations_first()`, orders.php), so a split's old package gives its stock back before the new one takes it (the take stops at zero).

## Can the tracking number be pushed to n11?
- No. The n11 REST order integration has no such service. Shipping goes through n11's contracted carriers (`PUT /rest/delivery/v1/collectionRequest`, HLZ/CEVA/BL) and n11 assigns the number.

Related: docs/memory/commerce/n11-api-facts.md
