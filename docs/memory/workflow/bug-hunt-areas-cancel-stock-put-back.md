---
name: bug-hunt-areas-cancel-stock-put-back
description: Bug hunt of a cancel's stock put-back and a restore's take again (2026-12-03): no code fault found, what read clean, the untracked-then-tracked line sent as an issue, what is left
---

## Which area was it?
- Putting stock back on cancellation, built by CK1 to CK3 (#12891, #12940, #12979): `pg_order_stock_put_back()`, `pg_stock_put_back_units()`, `pg_stock_put_back_record()`, `pg_order_stock_put_back_units()`, `pg_order_stock_take_again()`, `pg_order_cancel_puts_stock_back()` (`includes/fn/stock_sales.php`).
- Also `pg_bundle_return_stock()` (`includes/fn/bundles.php`), the put-back block of `process_order_cancellation()` and `pg_order_restore_cancelled()` (`includes/fn/ecommerce.php`), the cancel box's switch and the Restore confirm (`includes/fn/order_view.php`, `view_order.php`), the list's confirms (`view_orders.php`), the API's `put_stock_back`, `mp_order_cancel()`, `parasut_order_took_stock()`.

## What was fixed?
- Nothing: no fault in the area's code. The unit tests (`stock_taken`, `order_cancel_effects`, `view_order_restore_button`, `parasut_product_stock`) pass.

## What was read and found clean?
- Cancel, Restore, cancel again: the second cancel gives back only what the restore took (`stock_taken` raised by the take again, `stock_returned` cleared); a short restore leaves the line short and the next cancel gives that much.
- A bundle: components put back and taken again from their stored rows (`order_item_components.order_id` is written at the sale); the switch's count reads the same rows as the put-back.
- The switch off, the API's `put_stock_back: false` (the router turns "false"/"0" into false) and a shipped order's default: nothing written. Bulk cancel, the customer's cancel, the Workspace, the unpaid transfer job and the full-refund cancel take the default.
- A marketplace order: its own cancel puts back always with source `marketplace`; a staff cancel takes the switch; the import took from the default location and the put-back returns there.
- Two cancels or two restores at once: the guarded status writes let one through. An ERP return or cancel of an order's invoice moves no count (`stock_wanted = 0`); a customer return writes no stock.
- Paraşüt: a cancelled order with `stock_returned` holds no stock; a staff cancel with the switch off still does.

## What is left?
- A line of a product that tracked no stock when sold keeps `stock_taken` NULL; if tracking is switched on before the order is cancelled, the put-back reads NULL as "all asked" and adds units that never left. Sent as a `bug` issue (the writers or the NULL rule must change, which touches the oversold warning).
- An order marked shipped without a tracking number (Mark Shipped, shipped quantities) counts as not shipped for the default, as `decisions-made-product-141.md` words it ("unless the order has a tracking number"): not changed.
- A marketplace order from before step 11.0.268 cancelled by its marketplace before CK1 kept `stock_taken` NULL; restored and cancelled again, it gives its quantity a second time. Old data only; not changed.
- A restore and a cancel racing on the same order can leave the restore's units taken while the order is cancelled again; not changed.
