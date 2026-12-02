---
name: decisions-made-schema-62
description: Decisions made, schema part 62 (2026-12-02): the units a cancel puts back are stored on the order line and on a bundle's component row, in two new stock_returned columns
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-61.md`.

## Is what a cancel puts back stored on the line? (owner, 2026-12-02, agent channel poll 23, message 345)
- Before: `order_items.stock_taken` and `order_item_components.stock_taken` held what a sale took (`decisions-made-schema-33.md`); a put-back only lowered them, so nothing said whether a cancel had put stock back or how much.
- How it came up: poll 22 the same day (`decisions-made-product-141.md`): a cancel puts the stock back and a restore takes it again. Without a record a restore cannot tell a line the cancel emptied from a sale made while the stock was short.
- The question, with its cost said: two new columns; the other way offered was none, a restore then taking whatever the line does not hold, which can be more than the first sale took.
- Owner: "Evet, iki sütun eklensin".
- Decided: `order_items.stock_returned` and `order_item_components.stock_returned`, INT UNSIGNED NULL, added by a migration step of the open version with the idempotent helper. A put-back adds its units there; a restore takes at most that many again and clears it.
- Read by: the restore, the order screen ("Stock put back: N units") and `parasut_order_took_stock()`.
- Running sites: the columns start NULL; no stored figure changes.
- Where it lives: `commerce/order-stock-taken.md`, `commerce/order-cancel-stock.md`.

Related: docs/memory/workflow/decisions-made-schema-61.md, docs/memory/workflow/decisions-made-schema-33.md, docs/memory/commerce/order-cancel-stock.md
