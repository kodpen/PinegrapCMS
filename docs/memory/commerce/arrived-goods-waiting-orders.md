---
name: arrived-goods-waiting-orders
description: Goods that come in go to the orders that already wait for them (stock_taken below the quantity), oldest line first; the rest goes on sale and only that is announced
module: stock_waiting
---

## Who gets the goods that come in?
- Architect (2026-12-24, #19470): the orders that already wait take their units at once, oldest line first, also a part; what is left goes on sale. Before, a delivery of 10 was sold whole although 6 pieces were owed to buyers who already waited.
- One function, `pg_stock_give_waiting($product_id, $before)` (`includes/fn/stock_waiting.php`, `require_once` where needed), called after the writer's own write and commit and before it announces the product. The stock did not rise: nothing happens.

## Which writers ask it?
- `pg_product_stock_changed()` for the sources `panel`, `barcode`, `bulk_edit`, `count`: product screen, list and file manager cells, both bulk edits, barcode increase, the short pick's count.
- By themselves: `erp_stock_apply_pending()` (purchase invoices, sales returns), `erp_stock_count_apply()`, the product import, `api_inventory_apply()` (Site API), `ws_change_write_stock()`.
- `pg_stock_transfer()` calls `pg_stock_waiting_serve()`: units reach the location where an order waits. One announcement follows, when the total is another than before.
- Opening a location that was closed to sale (`pg_stock_location_set_closed()`, `stock-locations-closed.md`): right after its commit.
- Not: a supplier feed's stock (what the supplier holds, nothing came in), a cancel's or a deleted order's put-back, a bundle (its components are served), a product whose tracking was just switched on.

## Which lines wait, for how many units?
- `pg_stock_waiting_lines()`: active lines and bundle components with a delivery, `stock_taken` recorded below what was asked, orders `complete` / `exported`, no counter sale, last 90 days (`PG_PICK_WAITING_DAYS`); a line sold on pre-order for a day in them or ahead, or put off to one since, up to 365 days back (`pg_preorder_line_recent_sql()`, read by a shelf count's and Pack's held units too).
- `pg_stock_waiting_owed()`: units still to send (`units-to-send.md`: tracking, shipped quantity, refunds before sending) less those taken and not yet sent. `ship_date` is not read.
- Stock Planning's owed units are the same lines (`erp/erp-stock-plan-owed-units.md`): a unit given leaves the stock and the owed units together.

## How is it kept right beside other writers?
- `GET_LOCK` per product: the second of two deliveries reads what the first gave. A line is locked over the `stock_taken` it was read with and while its order stands; the units leave by the guarded stock writer and the line is raised in the same transaction (`pg_stock_waiting_take()`), so a server that stops in between loses no unit (PR #20857).
- With stock locations a line takes at its order's location only, and nowhere while that one is closed to sale. The stock history shows the take as reason `checkout` with the order number and a note.
- A cancel gives the units back by its own path, since `stock_taken` holds them.

## What is said?
- `inventory.changed`, `stock.low`, the marketplaces, the back-in-stock notices and the API's answer carry what is left. All given: the product stays sold out with its old "out of stock since" day, and nobody is mailed.
- An activity log line, and a notice (`pg_stock_waiting_texts()`) on Edit Product, the barcode screen, an issued invoice, an applied count, a make saved or undone (#23187): units given, order numbers, now on sale. An open count's line says it before the apply.

## What are its limits?
- A line sold while its product tracked no stock records 0 taken (`order-stock-taken.md`), so once tracking is on it reads as waiting for up to 90 days unless its sending was recorded.
- An order older than 90 days with nothing recorded is not served, unless it was a pre-order (above).

Tests: `tests/stock_waiting_test.php`.

Related: docs/memory/commerce/order-stock-taken.md, docs/memory/commerce/units-to-send.md, docs/memory/commerce/order-cancel-stock.md
