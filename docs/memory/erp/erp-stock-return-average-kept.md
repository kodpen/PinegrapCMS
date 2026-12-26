---
name: erp-stock-return-average-kept
description: The average cost from before a return to the supplier is kept on the return's stock move and put back when the return is cancelled; when it is not, returns made before 11.0.441, the base move
---

## What does a cancelled return to the supplier do to the average cost? (#21724, PR #21803)
- It stands where it stood before the return. `erp_stock_record()` writes the average and the units it ran over on the return's move, in the same transaction: `erp_stock_moves.average_before_fine` (millionths) and `average_before_units` (DECIMAL(15,4), as `erp_product_costs.costed_quantity`), NULL on every other move. The cancellation puts both back (`erp_stock_average_before()`).
- Architect (2026-12-26): only what was stored at the return can leave the valuation where it stood.
- Before, the cancellation worked the goods into the average again over the units on hand. 10 at 100.00, 5 at 200.00, 4 at 300.00, documents not changing stock, the 5 returned and that return cancelled: 200.00 for 300.00. With documents changing stock it happened once goods were sold.

## When is it not put back?
- Another purchase, return to the supplier or cancellation of one stands between the two, read from the moves. One that was itself undone in between does not stand. Then the average is worked out as before.
- A cost was typed in Opening costs after the return had taken the cost row away: the typed cost stays in the average.
- A sale and a stock count never stand in the way: neither moves the average.
- Two returns cancelled in either order end where the average stood before both; in between, the first cancellation is worked out.

## What about a return made before step 11.0.441?
- Its columns are NULL and its cancellation is worked out as before. No row is filled and no stored average is changed.
- Working back through the purchases (`erp_stock_average_replayed()`) for whole units too was tried for these and left out: it mended 222 to 293 of 600 random histories with documents not changing stock, but where a part of the purchase went back it made 49 to 57 of 600 worse.

## What does the move to another base currency do?
- `average_before_fine` is converted at the move's rate with the other costs (`pg_base_move_erp_tables()`, `millionths`), so a return cancelled after it puts back a figure in the new currency.

Tests: `tests/erp_purchase_undone_test.php`, `tests/base_move_erp_test.php`.

Related: docs/memory/erp/erp-purchase-undone-cost.md, docs/memory/erp/erp-stock-feed-taken-back-cost.md, docs/memory/erp/erp-base-currency-move.md
