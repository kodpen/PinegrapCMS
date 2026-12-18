---
name: products-quick-edit-stock-retry
description: Products list quick edit: after a stock "changed" refusal the cell opens with the stored count the answer reports, so a retry is saved without reloading the list
---

## What happens after a stock cell is refused with `changed`?
- The refusal answer of `pg_pb_quick_update()` is built by `pg_pb_quick_stock_changed_answer()` (pure): `ok` false, code `changed`, the same message ("The stock of this product changed after the list was drawn: it is now N. …") and `stored`, the count stored now as text.
- The driver (`assets/js/pg_list_table_edit.js`, `D.takeRefused()` with the pure `refusedStored()`) sets the cell's `data-pg-edit-value` to `stored`, so the next save posts `was` = the reported count and a new count is written.
- A field the person typed in keeps their value; a field they did not (a row refused by "Apply to N selected rows") shows the stored count. The note under the field stays.
- Only an answer carrying `stored` (a string or a number) does this: no other list's endpoint sends it, so their refusals behave as before.

## Why? (#16399)
- The refusal left `data-pg-edit-value` at the drawn count, so every retry posted the old `was` and `pg_pb_stock_save_action()` answered `conflict` again until the list was reloaded. Edit Product draws its screen again with the stored count after the same warning; the list now does the same for the one cell.

## Where is it tested?
- `tests/product_quick_stock_retry_test.php` (the answer, a retry over the reported count is `write`, `refusedStored()` in Node).

Related: docs/memory/commerce/products-quick-edit-hunt.md, docs/memory/commerce/product-stock-edit-was.md
