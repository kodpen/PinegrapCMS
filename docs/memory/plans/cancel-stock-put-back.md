---
name: cancel-stock-put-back
description: Plan (owner 2026-12-02, polls 22 and 23): a cancelled order's stock is put back, asked in the order screen's cancel box, and taken again on restore; steps CK1-CK3
priority: 6
---

## What is asked?
- Owner (2026-12-02, agent channel poll 22): "İptal penceresinde sorulsun" (`workflow/decisions-made-product-141.md`). Poll 23: the units a cancel puts back are stored on the line (`workflow/decisions-made-schema-62.md`).

## What is there today?
- `process_order_cancellation()` (`includes/fn/ecommerce.php`) has no stock step, and `pg_order_restore_cancelled()` none either. Only a marketplace's own cancel puts stock back: `mp_order_cancel()` calls `mp_order_return_stock()` (`includes/api/outbound/orders.php`).
- What a sale took is on the line: `order_items.stock_taken`, `order_item_components.stock_taken` (`commerce/order-stock-taken.md`).
- `mp_order_return_stock()` checks no order type, but: it reads saved-for-later lines too (never taken, their figure is NULL, so their whole quantity would come back); plain lines go to the default location, not the order's (`orders.stock_location_id`); a NULL figure stays NULL, so a second cancel gives the quantity back again.
- `pg_bundle_take_stock()` inserts component rows on every call: it cannot take again for a restored order.
- `parasut_order_took_stock()` guesses from `cancelled_by` whether a cancelled marketplace order still holds its stock.

## Which rules hold?
- The put-back gives only what the sale took (`pg_stock_taken_put_back()`), once: the status UPDATE of a cancel changes a row once.
- The default where nobody is asked: put back unless the order has a tracking number (`_order_has_shipped()`). A counter sale has none, so its cancel puts back: the sale is undone at the counter.
- A marketplace's own cancel puts back always, as today (`commerce/marketplace-order-status-sync.md`).
- A restore takes again what the cancel put back, as far as the stock holds; never more than that.
- Not changed: a customer return's restock, event places and tickets (their own steps of a cancel), orders cancelled before this plan.

## Which steps?
- CK1 (M) The record and the two functions: put back, take again. Schema step.
- CK2 (M) The cancel and the restore call them; every caller's default; the API's option; Paraşüt reads the record.
- CK3 (M) The screens: the cancel box's switch, the confirm texts, the cancelled order's row, Restore's text. Opened on a sandbox.

## Which order?
- One after the other, each waits for the one before it. CK3 works in `view_order.php` and starts after OS1 of `shop-desk-first-use.md` has landed: it replaces OS1's line "The stock is not put back".
- Details: `cancel-stock-put-back-steps.md`.

## What waits for the owner?
- Nothing.

## Close-out
- CK3's worker writes `commerce/order-cancel-stock.md` (the rule, the default, the record, the callers), corrects `commerce/order-stock-taken.md` and `order-cancellation-flow.md`, and deletes the two plan files.

Related: docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/order-cancellation-flow.md, docs/memory/plans/shop-desk-first-use.md
