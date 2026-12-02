---
name: cancel-stock-put-back-steps
description: Steps CK1 to CK3 of cancel-stock-put-back: the stock_returned record and the put-back and take-again functions, the cancel's and the restore's callers, the order screen's switch
---

## CK1: what is stored and which functions are written?
- Schema step in the open version, the idempotent helpers, rerun twice on a dev DB: `order_items.stock_returned` and `order_item_components.stock_returned`, INT UNSIGNED NULL, beside `stock_taken`. The PR body names the `[SCHEME]` item.
- `pg_order_stock_put_back($order_id, $source)` in `includes/fn/stock_sales.php`, made from `mp_order_return_stock()`, which becomes a call to it:
  - active lines only (`pg_order_item_active_sql()`); untracked products skipped;
  - units per line and per component: `pg_stock_taken_put_back()`; a tracked line with no figure gives its quantity once and is recorded 0 after;
  - plain lines go back to the order's own location (`pg_stock_order_item_location()`), as components do;
  - each write lowers `stock_taken` and adds the units to `stock_returned`; the product is announced as a sale's take announces it (`pg_product_stock_changed()`), unless the comment in `mp_order_return_stock()` gives a reason that holds for every order;
  - returns the units put back.
- `pg_order_stock_take_again($order_id, $source)`: for every line and component with `stock_returned` above 0, takes the smaller of that and the stock now, at the order's location; raises `stock_taken` by what it took, clears `stock_returned`; returns taken and short. It works on the stored component rows, never through `pg_bundle_take_stock()`.
- Nothing calls the two yet but the marketplace's cancel. Tests: the pure parts, in `tests/stock_taken_test.php`.

## CK2: who calls them?
- `process_order_cancellation()` gets a sixth parameter `$put_stock_back = null`: null puts back unless `_order_has_shipped()`; true and false force it. The step runs after the guarded status UPDATE, before the mail; the order's log gets "Stock put back: N units"; the result carries `stock_put_back`.
- Callers (`commerce/order-cancellation-flow.md` lists them): `mp_order_cancel()` passes true and drops its own call; `job.php`'s unpaid bank transfer cancel, `cancel_order.php`, the list's bulk cancel, the Workspace and the full-refund cancel take the default; the API's cancel takes an optional boolean `put_stock_back` (schema and MCP tool with it, `php tools/check_api_schema.php`). The order screen's cancel keeps the default until CK3.
- `pg_order_restore_cancelled()` calls `pg_order_stock_take_again()` and logs what it took and what the stock could not give.
- `parasut_order_took_stock()`: a cancelled order holds no stock when its lines carry `stock_returned`; the `cancelled_by` reading stays for orders cancelled before this step.
- Tests for the default's pure rule (tracking number, forced value).

## CK3: what do the screens say?
- Order screen's cancel box (`#order-cancel-modal`): a switch "Put the stock back", shown when a line took stock; on with no tracking number, off with one; under it "N units go back to the stock". The line OS1 wrote for the stock goes.
- A counter sale's box says the same; its help adds that the goods are expected back at the counter.
- The list's row and bulk cancel confirm: "The stock of orders with no tracking number is put back."
- A cancelled order shows "Stock put back: N units" among its cancel rows; Restore's confirm says "N units are taken from the stock again, as far as it holds."
- The look's switch and help from the Design examples screen; texts through `lang()` and `php tools/tr_add.php`; opened on a sandbox, wide and phone, "Screen check" filled.
