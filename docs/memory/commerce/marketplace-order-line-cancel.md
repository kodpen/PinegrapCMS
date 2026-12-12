---
name: marketplace-order-line-cancel
description: An imported marketplace order line cancelled while the package goes on (#15034): when it drops, stock, total, the lines_json record, the warning, the order screen
module: marketplace_line_cancel
---

## What happens to a line cancelled after import?
- Owner (2026-12-12, channel poll 112): "Kalem siparişten düşsün". On an open package that is neither shipped nor invoiced, the line's units leave the local order, the total is worked out again and the stock that sale took comes back. No refund, no customer e-mail.
- Before (#15034): the known-package branch of `mp_import_order()` only updated `remote_status`; the order kept the cancelled TikTok Shop item to pick, in its total, with its stock taken.

## Which lines drop?
- Only lines the connector names cancelled: capability `order_line_cancels($package)` (`connectors/base.php`). A line missing from an answer never drops (a partly read answer must not delete order lines). Today only TikTok Shop declares it: `cancelled_lines` from items whose `display_status` is CANCELLED (`pg_tiktok_shop_package_cancelled_lines()`).
- `mp_line_cancel_compare($held, $live, $cancelled)` (`includes/fn/marketplace_line_cancel.php`): lines keyed on code, sku, unit price, unit discount; a key drops min(cancelled, held − live) units.
- Every held unit cancelled on an open package is the package cancel (`mp_order_cancel()`), not a line drop. TikTok already answers such a package CANCELLED.
- A drop only while `mp_order_stage()` is `open`; a shipped or delivered package only warns (below), a cancelled one is left to the package cancel.

## What stops a drop?
- `mp_line_cancel_block()`: an address with a ship date or any tracking number on the order ('shipped'); a Paraşüt invoice id on the order or any ERP sales invoice not cancelled ('invoiced', the e-document hangs off it). An ERP invoice on paper counts too: its total would no longer match.
- Then the order is unchanged and the map row's note (`last_error`) gets one sentence per line, written once however many passes see it, plus a Site Log line. A note takes the package out of auto-accept and the shipment report, as any note does.

## How is a drop recorded, and why does stock come back once?
- The map row's `lines_json` is the record: each line's `quantity` is what the order holds, `dropped` the units cancelled after import. The pass compares with it, not with the order rows.
- The claim: `UPDATE … SET lines_json = new WHERE lines_json = old`; only the pass that changes it writes. A webhook and the scheduled pull seeing the same line give the stock back once (like the `'already'` rule of `marketplace-order-status-sync.md`).
- `mp_order_line_drop()`: the order line (same product, same price) loses the units or is deleted (bundle components with it); stock back is `pg_stock_taken_put_back()` of what it took, through `pg_stock_put_back_units()` / `pg_bundle_return_stock()` (source `marketplace`). `stock_taken` is lowered; `stock_returned` is set back as it was, so a later cancel's Restore does not take the dropped units again (`order-stock-taken.md`).
- Total: `mp_order_totals()` over the lines still held, with the order's shipping; audit line as a job, `erp_order_profit_mark()`, a Site Log line naming product, units and amount.

## Where is it shown?
- The Imported orders card shows the map row's note as before.
- The order screen (`view_order.php`): for a `marketplace` order, a "Marketplace note" alert with the note and a "Cancelled on the marketplace after the import" alert listing the dropped lines (`mp_line_cancel_order_notes()`).

## What is not done?
- No schema change. No refund (the marketplace pays the buyer). A line kept with no figure (`stock_taken` NULL) stays NULL: its lowered quantity is what a later cancel gives.

Related: docs/memory/commerce/marketplace-order-status-sync.md, docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/marketplace-tiktok.md
