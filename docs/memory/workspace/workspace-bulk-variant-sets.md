---
name: workspace-bulk-variant-sets
description: Many variant products in one card: a bulk create of the kind variant_set, up to twenty sets a card, each row checked and written as the single variant_set create, one set a slice
---

## Can many variant products be made with one card?
- Yes: a bulk create (`action` `bulk`, `bulk` `{action: "create", rows: [...]}`) of the kind `variant_set`. A row holds the fields one `variant_set` create takes (`workspace-variant-set-change.md`): name, axes, variants, price, price_rules, parent_name and the shared fields. At most 20 rows a card.
- Pinegrap AI proposes it with `propose_bulk_change`; Claude and applications with `workspace.changes.propose`. The kind is made in bulk only: many sets are not changed or deleted by one card.

## Who checks and writes a row?
- The single create's own functions (`ws_change_create_check()`, `ws_change_check()`, `ws_change_write()`), so a set is planned and made by `commerce/variant-set-whole.md` and nowhere else.
- A proposal with a row that cannot be written is refused whole and names the row, as a bulk create of products does. At Apply only that row fails, with its reason, and the others are made.

Related: docs/memory/workspace/workspace-bulk-create.md, docs/memory/workspace/workspace-variant-set-change.md, docs/memory/commerce/variant-set-whole.md
