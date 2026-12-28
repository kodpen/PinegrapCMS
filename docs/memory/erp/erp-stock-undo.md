---
name: erp-stock-undo
description: A cancelled or returned ERP invoice changes the stock by no more than its own move did; where that figure is kept (stock history, or stock_changed on the move)
module: stock_locations
---

## What does a cancellation or a return give back?
- What the sale really took (`erp_stock_undo_delta()`, `includes/erp/stock.php`, #18845): a sale of 3 with 1 at the default location takes 1, and its cancellation gives 1. Before, it gave 3: two pieces that never existed went on sale.
- The undoing of a make follows the same rule (`erp-make-ledger.md`).
- A customer's return gives at most what its line still has out, after the line's other returns and their cancellations. A cancelled return takes out what the return gave.
- The cost on the move is the invoice's, unchanged.

## Where is the figure read?
- `erp_stock_move_counted()`: with stock locations, the sum of the `stock_moves` rows with ref `erp:<move id>`; no row means nothing moved. A product untracked at the apply (`stock_applied` 2) counts 0.
- On a site without locations, and for a move from before the first location: `erp_stock_moves.stock_changed`, signed, written by `erp_stock_apply_pending()` for every move on any site (#18854). 0 for a product that tracked no stock.
- NULL there (a move applied before the column) or no column (`pg_schema_has()` is asked): not known, and the whole quantity comes back, as before. One unknown move of a line makes the line unknown. Nothing is filled in backwards (`workflow/decisions-made-schema-87.md`).
- Symptom: stock 1, a typed sale of 3, cancelled: the stock stood at 3.

## How exact is the figure beside a checkout?
- Without locations the count is written against the quantity that was read (`AND inventory_quantity = …`), read again up to three times; the last try writes without that condition, so a move is never left out. A count set by hand between the two moves stays: only the pieces of the move are added to it.

Tests: `tests/erp_stock_undo_counted_test.php`.

Related: docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/commerce/order-stock-taken.md
