---
name: marketplace-order-line-cancel
description: An imported marketplace order line cancelled while the package goes on (#15034): when it drops, stock, total, the lines_json record, the warnings, where shown
module: marketplace_line_cancel
---

## What happens to a line cancelled after import?
- Owner (2026-12-12, channel poll 112): "Kalem siparişten düşsün". On an open package that is neither shipped nor invoiced, the line's units leave the local order, the total is worked out again and the stock that sale took comes back. No refund (the marketplace pays) or e-mail.
- Before (#15034) the item stayed on the order, its total and its stock.

## Which lines drop?
- Only lines the connector names cancelled: capability `order_line_cancels($package)`. A line missing from an answer never drops. Only TikTok Shop declares it (`cancelled_lines`: `display_status` CANCELLED).
- `mp_line_cancel_compare($held, $live, $cancelled)`: key code, sku, unit price, unit discount; drops min(cancelled, held − live) units.
- Every unit cancelled on an open package: the package cancel (`mp_order_cancel()`). A drop only while `mp_order_stage()` is `open`; shipped or delivered only warns.

## What stops a drop?
- `mp_line_cancel_block()`: an address with a ship date or any tracking number on the order ('shipped'); a Paraşüt invoice id on the order or any ERP sales invoice not cancelled ('invoiced', the e-document hangs off it). Architect (2026-12-12): an ERP invoice on paper counts too.
- Then the order is unchanged. The held line in `lines_json` gets `warned` (units) and `warned_as` (shipped/invoiced) through `mp_line_cancel_warn_lines()`, with the same guarded write, recorded and logged once (Site Log, with the order number) however many passes see it.
- Never in `last_error`. Architect (2026-12-12): it means "this package left the job" (shipment report and auto-accept select `last_error = ''`).

## How is a drop recorded, and why does stock come back once?
- The map row's `lines_json` is the record: each line's `quantity` is what the order holds, `order_item_id` its row, `dropped` the units cancelled after import, `dropped_discount` the discount they carried, `unmatched` units no row held, `warned`/`warned_as` a cancel the order could not follow. The pass compares with it, not the order rows.
- The notes name a dropped line's amount with `mp_line_cancel_dropped_amount()` (`dropped_discount`, else the unit discount per unit). Before #15623 2 of 3 units at 10.00 less 1.00 read 19.00.
- Other readers go through `mp_sync_package_from_row()` (auto-accept, shipment report, invoice push, labels, pack); a line with `quantity` 0 is left out of marketplace calls.
- The claim: `UPDATE … SET lines_json = new WHERE lines_json = old`; only the pass that changes it writes. A webhook and the pull seeing the same line give the stock back once.
- `mp_order_line_drop()`: the row the import wrote loses the units or is deleted (none found: `marketplace-line-cancel-row.md`); stock back is `pg_stock_taken_put_back()` (source `marketplace`); `stock_taken` lowered, `stock_returned` set back so a later Restore does not retake them.
- Total: the order's own figures less what the drops took off rows (`mp_order_totals_after_taken()`); shipping stays; audit line, `erp_order_profit_mark()`, a Site Log line.

## Where is it shown?
- One pure function holds the wording: `mp_line_cancel_notes($lines, $currency)` (array or `lines_json`): warned, "Cancelled on the marketplace, still on this order" (warning); unmatched (warning, `marketplace-line-cancel-row.md`); dropped, "Cancelled on the marketplace after the import" (info); one sentence a line.
- The order screen (`view_order.php`): "Marketplace note" (a real `last_error`), then each note as an alert.
- The Imported orders card (`marketplace_settings.php`): under a row's status, one small line a note (`.mp-line-note`), explanation on hover.


Related: docs/memory/commerce/marketplace-line-cancel-row.md, docs/memory/commerce/marketplace-order-status-sync.md, docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/marketplace-tiktok.md
