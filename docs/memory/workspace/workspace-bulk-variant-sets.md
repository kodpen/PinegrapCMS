---
name: workspace-bulk-variant-sets
description: Many variant products in one card: a bulk create of the kind variant_set, up to twenty sets a card, each row checked and written as the single variant_set create, one set a slice
---

## Can many variant products be made with one card?
- Yes (PR #20424, `includes/workspace/bulk_variant_sets.php`): a bulk create (`action` `bulk`, `bulk` `{action: "create", rows: [...]}`) of the kind `variant_set`. A row holds the fields one `variant_set` create takes (`workspace-variant-set-change.md`): name, axes, variants, price, price_rules, parent_name and the shared fields. At most 20 rows a card (`WS_BULK_SETS_MAX`), one set a slice (`WS_BULK_SETS_STEP`).
- Pinegrap AI proposes it with `propose_bulk_change`; Claude and applications with `workspace.changes.propose`. The kind is made in bulk only: many sets are not changed or deleted by one card.

## Who checks and writes a row?
- The single create's own functions (`ws_change_create_check()`, `ws_change_check()`, `ws_change_write()`), so a set is planned and made by `commerce/variant-set-whole.md` and nowhere else.
- A proposal with a row that cannot be written is refused whole and names the row, as a bulk create of products does. At Apply only that row fails, named by the set, with its reason, and the others are made.

## What is held between the rows?
- `ws_bulk_sets_clash()`: no group name, SKU or barcode twice on the card (a barcode may not be another set's SKU), and no `parent_name` that is a set of the same card. One new category or attribute for many rows is fine: the first makes it, the others find it.
- Sets that go on sale are made first (`ws_bulk_sets_order()`): a new category is on sale as the set it is made with is, so an off-sale set first would hide the others in the shop.

## What does the card show?
- Every set, those past the sixth folded, in the channel and in a talk: its name, the number of variants, the lowest and highest price, "goes on sale", "New with this set" (each new attribute, option and category once, on the first row that names it: `ws_bulk_sets_untold()`), then the shared fields under their labels, a long text cut at 80 characters.
- "Compare": in the channel each set opens its own matrix (`variantMatrix()` in workspace.js, the single card's too); in a talk one window lists every variant with the set named on its first row (`ws_bulk_sets_table()`, at most 400 rows, `WS_BULK_SETS_COMPARE_ROWS`).
- The rows are read once, at the proposal, and kept in its `snapshot`, in the language and currency of that moment.
- The line on products on sale without a picture counts the variants of the sets that go on sale.

Related: docs/memory/workspace/workspace-bulk-create.md, docs/memory/workspace/workspace-variant-set-change.md, docs/memory/commerce/variant-set-whole.md
