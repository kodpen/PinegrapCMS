---
name: decisions-made-schema-65
description: Decisions made, schema part 65 (2026-12-05): applying an ERP stock count keeps the sales and purchases made while it was open; a count line keeps the store's stock at its scan in a new column
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-64.md`.

## What does applying a stock count do with movements made while it was open? (owner, 2026-12-05, agent channel poll 47, message 574)
- Asked for issue #13161 (PR #13524). Applying a count set each product's stock to the counted figure, so a sale or a purchase booked between a line's scan and the apply was undone: a sold piece went back on sale, a received piece was lost.
- Owner: "Hareketler korunsun, yeni sütunla". Not chosen: keep the movements without a schema change, the stock at the scan kept in the column written at the apply (a product with stock 0 at its scan cannot be told from "unknown"); keep setting the counted figure and warn.
- Decided: on the apply a product's stock becomes the counted figure plus what the store's stock moved since the scan: counted + (stock now − stock at the scan). The screen says it on the line ("12 counted, 2 sold after the scan, stock becomes 10").
- Schema: `erp_stock_count_items.scan_stock`, a nullable integer, added by one migration step of the open version with the idempotent helper.
- Running sites: a line of a count opened before the update has no stock kept (NULL) and sets the counted figure, as before; no stored row is filled in.

## What are the architect's readings, not his words?
- The stock kept on a line is the store's stock at the last change of that line's count, a scan or a correction by hand.
- A line with no stock kept says on the screen that it sets the counted figure.
- Where it lives: `erp/erp-stock-count.md`.

Related: docs/memory/workflow/decisions-made-schema-64.md, docs/memory/erp/erp-stock-count.md
