---
name: order-stock-taken
description: order_items/order_item_components stock_taken (11.0.268, #10684) and stock_returned (11.0.299): what a sale took and a cancel put back; pg_order_stock_put_back() and pg_order_stock_take_again()
module: stock_sales
---

## What was wrong? (#10684)
- A marketplace cancel put back a line's whole quantity, and a bundle line's whole quantity of every component. A sale made with no stock or too little (back orders, a marketplace selling more than the shop holds) took less, so the cancel left stock the shop never had and pushed it to every marketplace. Example: C stock 0, bundle = 2 × C, one bundle sold and cancelled → C stock 2.

## What is stored? (owner, poll 171; `workflow/decisions-made-schema-33.md`)
- `order_items.stock_taken`, `order_item_components.stock_taken`: INT UNSIGNED NULL, step `upgrade_2026_11_0_stock_taken()`, label 11.0.268. NULL = not recorded (a line from before the step, an untracked product).

## Who writes it?
- `pg_stock_taken_record()` (`includes/fn/stock_sales.php`), each taker with what it took:
  - `pg_order_complete_line_stock()` (checkout, counter sale): 0 at no stock; without locations min(stock before, quantity), the unsigned column stopping at 0; with locations `pg_stock_sale_take()`'s `taken`.
  - `pg_bundle_take_stock()` (checkout, counter sale, marketplace): per component row, the same rule on per-bundle × quantity.
  - `mp_order_take_stock()` plain line: min(stock before, quantity), or with locations `pg_stock_total_write()`'s delta.

## What does a cancel put back? (`pg_order_stock_put_back($order_id, $source)`, `stock_sales.php`)
- `order_items.stock_returned`, `order_item_components.stock_returned`: INT UNSIGNED NULL, step `upgrade_2026_11_0_stock_returned()`, label 11.0.299 (owner, poll 23, `workflow/decisions-made-schema-62.md`). NULL = nothing put back.
- Active lines only (`pg_order_item_active_sql()`: a line saved for later took nothing); untracked products skipped. A bundle line gives back its stored component rows, a plain line its product; both to the order's location (`pg_stock_order_item_location()`), with move reason `cancel`.
- Units: `pg_stock_taken_put_back()` = the smaller of taken and asked; NULL taken gives the whole asked quantity once. `pg_stock_put_back_sql()` lowers `stock_taken` (NULL becomes 0) and adds to `stock_returned`, so a second call gives nothing. Returns the units put back.
- Announced as the order's take was (`pg_stock_put_back_quiet()`): a marketplace order's plain line stays quiet (stamp, priority-1 marketplace queue), everything else through `pg_product_stock_changed()`.
- Callers: only `mp_order_return_stock()` (source `marketplace`) until CK2 of `plans/cancel-stock-put-back.md`. `pg_bundle_return_stock()` was folded into it (PR #12889).

## What does a restore take again? (`pg_order_stock_take_again($order_id, $source)`)
- Each line or component row with `stock_returned` > 0 takes `pg_stock_take_again_amount()` = min(returned, stock now), at the order's location (`pg_stock_sale_take()`, reason `checkout`; without locations the total). `pg_stock_take_again_sql()` raises `stock_taken` by what it took and clears `stock_returned`.
- Works on the stored component rows, never `pg_bundle_take_stock()` (which inserts rows). Returns `taken` and `short`. A product that stopped tracking stock: record cleared, nothing taken or short. No caller until CK2.

## Who else reads it?
- Not changed: a customer return's restock (it counts goods in hand). The oversold warning reads `stock_taken` (`order-oversold-warning.md`, #10682).

Tests: `tests/stock_taken_test.php`.
