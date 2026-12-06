---
name: decisions-made-schema-63
description: Decisions made, schema part 63 (2026-12-04): an order line keeps the pre-order date it was sold with, in a new order_items.preorder_date column; no backfill
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-62.md`.

## Does an order line keep its pre-order date? (owner, 2026-12-04, agent channel message 415)
- Before: the order page, the HTML and plain-text receipts decided "Pre-order, ships from <date>" from today's product, so an old stock sale gained the note and a pre-order sale lost it once stock came in (#13255).
- Owner: yes, the column is added; the pre-order note is kept with the order line.
- Decided: `order_items.preorder_date` DATE NULL, added by a migration step of the open version with the idempotent helper; written when the order is placed; the order view widget and the plain-text receipt read the note from it.
- Running sites: orders placed before the step stay NULL and show no note; nothing is filled in afterwards (chosen over filling open orders from today's products).
- Where it lives: `commerce/product-preorder.md`.

Related: docs/memory/workflow/decisions-made-schema-62.md, docs/memory/commerce/product-preorder.md
