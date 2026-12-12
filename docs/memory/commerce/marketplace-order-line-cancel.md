---
name: marketplace-order-line-cancel
description: An imported marketplace order line cancelled while the package goes on (#15034): when it drops, stock, total, the lines_json record, the warning, the order screen
module: marketplace_line_cancel
---

## What happens to a line cancelled after import?
- Owner (2026-12-12, channel poll 112): "Kalem siparişten düşsün". On an open package that is neither shipped nor invoiced, the line's units leave the local order, the total is worked out again and the stock that sale took comes back. No refund, no customer e-mail.
- Before (#15034): the known-package branch of `mp_import_order()` only updated `remote_status`; the cancelled TikTok Shop item stayed on the order, in its total, its stock taken.

## Which lines drop?
- Only lines the connector names cancelled: capability `order_line_cancels($package)`. A line missing from an answer never drops. Today only TikTok Shop declares it (`cancelled_lines`: items with `display_status` CANCELLED).
- `mp_line_cancel_compare($held, $live, $cancelled)`: key code, sku, unit price, unit discount; drops min(cancelled, held − live) units.
- Every unit cancelled on an open package: the package cancel (`mp_order_cancel()`). A drop only while `mp_order_stage()` is `open`; shipped or delivered only warns.

## What stops a drop?
- `mp_line_cancel_block()`: an address with a ship date or any tracking number on the order ('shipped'); a Paraşüt invoice id on the order or any ERP sales invoice not cancelled ('invoiced', the e-document hangs off it). Architect (2026-12-12): an ERP invoice on paper counts too, its total would no longer match.
- Then the order is unchanged. The held line in `lines_json` gets `warned` (units) and `warned_as` (shipped/invoiced) through `mp_line_cancel_warn_lines()`, with the same guarded write, recorded and logged once (Site Log) however many passes see it.
- Never in `last_error`. Architect (2026-12-12): it means "this package left the job"; the shipment report and auto-accept select `last_error = ''`, so a number entered later would never be reported.

## How is a drop recorded, and why does stock come back once?
- The map row's `lines_json` is the record: each line's `quantity` is what the order holds, `dropped` the units cancelled after import, `warned`/`warned_as` a cancel the order could not follow. The pass compares with it, not with the order rows.
- Other readers go through `mp_sync_package_from_row()` (auto-accept, shipment report, invoice push, labels, pack): the members pass through, and a line with `quantity` 0 is left out, so no marketplace call names a line the order no longer holds.
- The claim: `UPDATE … SET lines_json = new WHERE lines_json = old`; only the pass that changes it writes. A webhook and the scheduled pull seeing the same line give the stock back once (like the `'already'` rule of `marketplace-order-status-sync.md`).
- `mp_order_line_drop()`: the order line (same product and price) loses the units or is deleted; stock back is `pg_stock_taken_put_back()` of what it took (source `marketplace`); `stock_taken` lowered, `stock_returned` set back so a later Restore does not retake them (`order-stock-taken.md`).
- Total: `mp_order_totals()` over the lines still held plus the order's shipping; audit line, `erp_order_profit_mark()`, a Site Log line naming product, units, amount.

## Where is it shown?
- The order screen (`view_order.php`), for a `marketplace` order (`mp_line_cancel_order_notes()`): "Marketplace note" (a real `last_error`), "Cancelled on the marketplace, still on this order" (warned lines, warning), "Cancelled on the marketplace after the import" (dropped lines, info).
- The Imported orders card (`marketplace_settings.php`) still shows only `last_error`: reading `warned` there was left while #15130 held the file; a later change adds it.

## What is not done?
- No schema change, no refund (the marketplace pays the buyer).

Related: docs/memory/commerce/marketplace-order-status-sync.md, docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/marketplace-tiktok.md
