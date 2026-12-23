---
name: stock-holds-hunt
description: The first bug hunt of stock holds (2026-12-17): the completion that counted taken units twice, what read clean, what was left
module: stock_holds
---

## What was fixed?
- Completion kept the order's whole hold until every line had run its forms, e-mails, gift cards and campaigns, while the first line's units had already left the stock. Meanwhile another shopper's check took the units off twice (off the stock and as held): stock 2, this order holding 1 → the other cart's last unit read "removed, not available".
- Now `pg_order_complete_lines()` reads the order's rows once (`pg_stock_hold_order_held()`) and, right after each line's `pg_order_complete_line_stock()`, `pg_stock_hold_taken()` lowers or deletes the rows by what the line took (a bundle: its stored `order_item_components` × the line's quantity). The final `pg_stock_hold_release()` stays. A local sale holds nothing and runs no extra query. Pins: `test_stock_holds_after_take`, `_completion_frees_each_take`.

## What read clean?
- Placing (`pg_stock_hold_place()`): per-product `GET_LOCK` around the read and the upsert, id order, every hold dropped when one product is short; rows at another location or of products no longer needed go first.
- Clocks: placing, the checks, Edit Product and the sweep all compare PHP `time()` with `expires_at`; no MySQL `NOW()`.
- A failed query is fatal in `pg_db_run()`, so no read returns false as zero held.
- Locations: placing, `check_inventory()` and `pg_bundle_check_inventory()` use `pg_stock_order_location()`; the two checks may count at a pickup place while no method is chosen (`stock-pickup-cart-count.md`). No stock per variant exists (a variant is its own product).
- Releases: every way back in `submit_order.php` after the placing releases; the PayPal return goes straight to `submit_order.php`; the cart pages and widgets release on a real visit; every order delete goes through `delete_order()`.

## What was left?
- Edit Product's "Held in checkouts" (`pg_stock_hold_units_held()`) counts no rows of a product with back orders on, but a component with back orders on is held through a bundle whose own Backorder is off (#12945), and the bundle check reads that hold: the screen shows nothing while bundle buyers are cut. Display only; not changed.
