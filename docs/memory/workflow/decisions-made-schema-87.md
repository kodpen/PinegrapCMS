---
name: decisions-made-schema-87
description: Decisions made, schema part 87 (2026-12-23): erp_stock_moves gains the nullable column stock_changed, the units a move really changed, so a cancel or a return puts back only those
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-86.md`.

## May the open version add a column for the units a stock move really took? (owner, 2026-12-23, agent channel poll 394, message 6141)
- Why asked: on a site without stock locations an ERP sale larger than the stock (stock 1, sale 3) stops the stock at 0; cancelling the invoice or returning the goods then made the stock 3, and two pieces that never existed went on sale (#18854, read in the code). Sites with stock locations were fixed in #18845, where the stock history keeps the figure.
- Owner (2026-12-23): "Sütun eklensin". Not chosen: no column, the fault stays and the screens say the stock must be corrected by hand.
- Decided: `erp_stock_moves.stock_changed`, INT, nullable, with `install_add_column()` in the open version's step and in `baseline.sql`, after the step of part 86. Rerun twice on a dev database.
- `erp_stock_apply_pending()` writes it when it applies a move; the cancelling or returning move puts back only that many, as `order_items.stock_taken` does for orders.
- An older move keeps NULL and is counted as before, by its whole quantity. Nothing is filled in backwards.
