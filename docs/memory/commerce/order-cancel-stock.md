---
name: order-cancel-stock
description: A cancel's stock put-back and a restore's take again: the units not sent by default, the sent ones when asked, the callers, the box's two switches, the list's confirms, Restore, the API, Paraşüt
module: order_cancel_stock, stock_sales, order_view
---

## When does a cancel put the stock back?
- By unit, not by order: the units that have not left the shop go back, those that left stay out (architect, 2026-12-25, #21063; `workflow/decisions-made-product-370.md`). Before, an order sent in part gave back all its units or none.
- What left is `pg_units_to_send()`'s `sent` (`units-to-send.md`). A counter sale has none sent here: its goods wait there; a waiting pre-order gives back what was set aside for it. An old order with nothing recorded gives all back. A set's loose parts in a sent box count as sent: `pick-pack-parcels.md`.
- `process_order_cancellation()`: the sixth parameter `$put_stock_back`: the units not sent (null / true back); `$ask['sent_stock_back']` true: the sent ones too, off by default.
- One counter for every path: `pg_order_cancel_stock_offer()` (`here`, `sent`) and the write `pg_order_cancel_stock_back()` (`includes/fn/order_cancel_stock.php`), both by `pg_stock_put_back_parts()` for a line or a set's part (sets sent × pieces in a set). Units a return settled go back in neither.
- It runs after the guarded status UPDATE (once per order), only what the sale took (`order-stock-taken.md`). The log: "Order #N: stock put back: N units."; the result carries `stock_put_back`. A location turned off is told: `stock-put-back-note.md`.
- The orders that already wait take the freed units first (`pg_stock_put_back_units()`), the rest goes on sale.

## Who calls it with what?
- `mp_order_cancel()` (a marketplace's own cancel): both true, always; source `marketplace`.
- The order screen's cancel box: its switches (below); one not drawn, the default.
- Default: `cancel_order.php` (customer and row), the list's bulk cancel, `job.php`'s unpaid bank transfer cancel, the order screen's full-refund cancel.
- The Workspace: `restock`, `restock_sent`, set as the box. API and MCP: `POST /orders/{id}` with `status: cancelled` takes `put_stock_back` (units not sent) and `put_sent_stock_back` (the sent ones).

## What does the order screen's cancel box show?
- `pg_order_cancel_stock_switches($offer, $local)` (`includes/fn/order_view.php`, pure): up to two rows. "Put the stock back", on, with the units that have not left; "Put the sent units back", off, with their number. A row with no units is not drawn, an order sent in full has the second alone.
- The box posts `put_stock_back_shown=1` and `put_sent_stock_back_shown=1` beside the checkboxes; `pg_order_cancel_stock_asked()` reads each.

## What do the other screens say?
- Orders list: the row's and the bulk "Cancel Selected" confirm add "Units that have not left the shop go back to the stock."
- A cancelled order's Order Information: a row "Stock put back: N units" from `pg_order_stock_returned_units()` (the sum of `stock_returned`), none at 0.
- A cancelled order's lines carry no "Taken from stock" note: the put-back lowered `stock_taken`, and 0 of 3 read as oversold.
- Restore Order's confirm (`pg_order_view_restore_button($status, $units)`) adds "N units are taken from the stock again, as far as it holds."

## What does a restore do?
- `pg_order_restore_cancelled()` calls `pg_order_stock_take_again($order_id, 'panel')`: what was put back, less units refunded before sending (`order-refund-stock.md`), as far as the stock holds; logs `pg_order_restore_stock_line()` (taken, and units not in stock).

## How does Paraşüt read it?
- `parasut_order_took_stock()`: a cancelled order with `stock_returned` on a line or component holds no stock; older cancels read by `cancelled_by` (`erp/erp-parasut-product-card-opening-stock.md`).

Tests: `tests/order_cancel_stock_test.php`, `tests/stock_taken_test.php`, `tests/order_cancel_effects_test.php`, `tests/parasut_product_stock_test.php`.

Related: docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-cancel-box-effects.md
