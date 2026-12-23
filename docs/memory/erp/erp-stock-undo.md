---
name: erp-stock-undo
description: A cancelled or returned ERP invoice changes the stock by no more than the invoice's own move did; where that figure is kept and the site that has none
module: stock_locations
---

## What does a cancellation or a return give back?
- What the sale really took (`erp_stock_undo_delta()`, `includes/erp/stock.php`, #18845): a sale of 3 with 1 at the default location takes 1, and its cancellation gives 1. Before, it gave 3: two pieces that never existed went on sale.
- A customer's return gives at most what its line still has out, after the line's other returns and their cancellations. A cancelled return takes out what the return gave.
- The cost on the move is the invoice's, unchanged.

## Where is the figure read?
- `erp_stock_move_counted()`: with stock locations, the sum of the `stock_moves` rows with ref `erp:<move id>`; no row means nothing moved. A product untracked at the apply (`stock_applied` 2) counts 0.
- Not known for a move from before the first location, or on a site without locations: the whole quantity comes back (#18854).

Tests: `tests/erp_stock_undo_counted_test.php`.

Related: docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/commerce/order-stock-taken.md
