---
name: marketplace-line-cancel-hunt
description: Bug hunt of marketplace line cancels (2026-12-17): the row a drop picks when two lines share a product, a warning whose units drop later, the order in the warning's log
module: marketplace_line_cancel
---

## Which order row does a drop take its units off?
- Two package lines of one product at one price are two `order_items` rows (the import writes one a line, in line order). A record from before #15912 (no `order_item_id`) picks with `mp_line_cancel_pick_item()`: the row at the line's place (`mp_line_cancel_rank()`: earlier held lines of the same code, seller code and price that still hold a unit) when it holds the line's quantity, else the first row holding that quantity, else the row at the place or the last one.
- Before: always the first row. A cancel of 2 on a 3-unit line deleted a 1-unit row of the same product, the second unit stayed, and that row's `stock_taken` was given back.

## What happens to a warning when its units drop later?
- A line warned about while the order was invoiced drops once the invoice is cancelled. `mp_line_cancel_compare()` lowers `warned` by the dropped units and removes `warned`/`warned_as` at 0. Before, View Order showed the units both "still on this order" and "after the import" taken off.

## What does the warning's Site Log line say?
- `mp_line_cancel_warn_log_text()`: the marketplace, units, line, amount and the local order number. Before, the order was not named.

## What read clean?
- Stock given back once: the guarded `lines_json` write, the put-back of `stock_taken` only, `stock_returned` kept for Restore.
- Totals in integer minor units (`mp_order_totals()`, the discount share rounded with `round()`), in the order's own currency on View Order and the Imported orders card.
- The record is never overwritten for a package that has an order (only a failed one with none is taken again).

## What was left?
- Nothing open. The drop that found no row (mapping changed after the import, row removed on the order screen) was fixed by #15912: the row the import wrote, the order left as it is, the units marked `unmatched` with a warning (`marketplace-order-line-cancel.md`).

Related: docs/memory/commerce/marketplace-order-line-cancel.md, docs/memory/commerce/marketplace-line-cancel-row.md
