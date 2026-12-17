---
name: marketplace-line-cancel-row
description: The order row a marketplace line drop takes (the one the import wrote, order_item_id in lines_json) and a drop that finds none (#15912): order unchanged, units marked unmatched, a warning
module: marketplace_line_cancel
---

## Which order row does a drop take?
- Architect (2026-12-17, #15912): the import writes `order_item_id` into each held line (`mp_line_cancel_with_rows()`, no schema). `mp_line_cancel_choose_row()`: the named row while it is an active row of the order, else none (never another line's row). A record from before the ids keeps today's match (`mp_order_match_product()` + price, `mp_line_cancel_pick_item()`).

## What happens when a drop finds no row?
- A drop that finds no row changes nothing on the order: no row, no stock, no total. `mp_line_cancel_unmatched()` moves those units from `dropped` to `unmatched`; quantity stays lowered, so no retry and no marketplace call names them. Site Log: `mp_line_cancel_unmatched_log_text()` with the order number. `mp_order_apply_line_cancels()` answers 'unmatched' when no unit was taken.
- Warned once: one note through `mp_line_cancel_notes()` (kind `unmatched`, tone warning, "Cancelled on the marketplace, no row of this order matched it") on View Order and the Imported orders card; the guarded record write makes it once per cancel.
- Total: the order's own subtotal, discount, tax and total less what drops took off rows (`mp_order_totals_after_taken()`, slices through `mp_order_totals()`), never worked out again from the record: a total corrected on the order screen keeps its correction. `mp_order_line_drop()` answers the units it took.
- The record keeps `unmatched_discount` beside `unmatched`; the note's amount is `mp_line_cancel_unmatched_amount()`.
- GET /orders/{id} `marketplace_notes` lists `warned` and `dropped` only; unmatched lines are not in the API yet.
- The order's last-change stamp moves when no unit was taken, so GET /orders?modified_since= hands it out again.

## What was it before?
- Before (#15912): the drop matched by today's mapping; a changed mapping or a row removed on the order screen still lowered the total from the record, and a changed mapping could take another line's row at the same price.

Related: docs/memory/commerce/marketplace-order-line-cancel.md, docs/memory/commerce/marketplace-line-cancel-hunt.md
