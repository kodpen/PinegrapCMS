---
name: order-cancel-stock
description: A cancel's stock put-back and a restore's take again: $put_stock_back and its default, the callers, the cancel box's switch, the list's confirms, Restore, the API, Paraşüt
module: stock_sales, order_view
---

## When does a cancel put the stock back?
- `process_order_cancellation()`'s sixth parameter `$put_stock_back`: null = put back unless a parcel of the order left (`_order_has_shipped()`, `units-to-send.md`; a bought label alone did not); true / false force it. Rule: `pg_order_cancel_puts_stock_back()` (`includes/fn/stock_sales.php`).
- It runs after the guarded status UPDATE (once per order), before the refund and the mail, through `pg_order_stock_put_back()` (only what the sale took, recorded in `stock_returned`, `order-stock-taken.md`). The log gets "Order #N: stock put back: N units."; the result carries `stock_put_back` (units, 0 on every other answer). Units back at a location that is turned off are told: `stock-put-back-note.md`.
- Owner (2026-12-02): asked in the order screen's cancel box; paths with no box take the default (`workflow/decisions-made-product-141.md`). Before, a site cancel put nothing back and the box said "The stock is not put back: correct it by hand."

## Who calls it with what?
- `mp_order_cancel()` (a marketplace's own cancel): true, always; source `marketplace`, so the other marketplaces hear first.
- The order screen's cancel box: its switch (below); with no switch drawn, the default.
- Default (null): `cancel_order.php` (customer and row), the list's bulk cancel (`edit_orders.php`), the Workspace, `job.php`'s unpaid bank transfer cancel, the order screen's full-refund cancel (no box).
- API: `POST /orders/{id}` with `status: cancelled` takes an optional bool `put_stock_back` (schema row `orders.update`, so the MCP tool too); left out, the default.

## What does the order screen's cancel box show?
- A switch row "Put the stock back" under the effects list (`#order-cancel-modal`, view_order.php), drawn only when the cancel would put units back: `pg_order_stock_put_back_units()` counts what `pg_order_stock_put_back()` would give (`pg_order_stock_put_back_preview()`, pure). An order of untracked products, or one that took nothing, has no switch.
- `pg_order_cancel_stock_switch($units, $shipped, $local)` (`includes/fn/order_view.php`, pure): on until a parcel left, then off; its line "N units go back to the stock."; a counter sale adds "The goods are expected back at the counter."
- The box posts `put_stock_back_shown=1` beside the checkbox; `pg_order_cancel_stock_asked()` turns them into `$put_stock_back` (null with no switch, else on/off).

## What do the other screens say?
- Orders list: the row's and the bulk "Cancel Selected" confirm add "The stock of orders whose parcel has not left is put back."
- A cancelled order's Order Information: a row "Stock put back: N units" from `pg_order_stock_returned_units()` (the sum of `stock_returned`), none at 0.
- A cancelled order's lines carry no "Taken from stock" note: the put-back lowered `stock_taken`, and 0 of 3 read as oversold.
- Restore Order's confirm (`pg_order_view_restore_button($status, $units)`) adds "N units are taken from the stock again, as far as it holds."

## What does a restore do?
- `pg_order_restore_cancelled()` calls `pg_order_stock_take_again($order_id, 'panel')`: what the cancel put back, as far as the stock holds; logs `pg_order_restore_stock_line()` (taken, and units not in stock).

## How does Paraşüt read it?
- `parasut_order_took_stock()`: a cancelled order with `stock_returned` on a line or component holds no stock; older cancels read by `cancelled_by` (`erp/erp-parasut-product-card-opening-stock.md`).

Tests: `tests/stock_taken_test.php`, `tests/order_cancel_effects_test.php`, `tests/view_order_restore_button_test.php`, `tests/parasut_product_stock_test.php`.

Related: docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-cancel-box-effects.md
