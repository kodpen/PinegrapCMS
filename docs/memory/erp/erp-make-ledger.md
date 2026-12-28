---
name: erp-make-ledger
description: How a make (goods in, other goods out, no recipe) stands in the stock ledger: the tables erp_makes and erp_make_items, the move kinds make_out, make_in and make_undo, and the average cost
module: stock_cost
---

## What is a make in the ledger? (#20547)
- Goods leave the stock at their average cost and the sum is shared over the goods that came out, which enter the stock with that cost. No recipe is kept.
- `erp_stock_moves.kind` has `make_out`, `make_in` and `make_undo`; `line_id` is the `erp_make_items` row, `invoice_id` stays 0.
