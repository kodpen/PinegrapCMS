---
name: decisions-made-schema-82
description: Decisions made, schema part 82 (2026-12-22): a column on ws_wtable_rows and ws_wtable_row_bin that names the flow which added a Data table row
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-81.md`.

## Does a Data table row keep which flow added it? (owner, 2026-12-22, agent channel poll 363, message 5453)
- Before: `ws_wtable_rows` kept who created a row (`created_by`) and the message it came from (`via_message_id`), but not whether a flow wrote it. A flow writes as its owner, so a row the flow added and a row its owner typed looked the same.
- Asked with the product question of `decisions-made-product-289.md`: delete every row that carries a deleted submission's link, or only the rows a flow added. The second needs the mark. Owner (2026-12-22): "Yalnız akışın eklediği satır silinsin".
- Decided: one column on `ws_wtable_rows` that holds the id of the flow which added the row, 0 for every other row, and the same column on `ws_wtable_row_bin` so a binned row keeps it and a restore brings it back. No other column, no table, no index.
- Architect (2026-12-22): the bin's copy is read as part of the one mark he approved, not as a second change; a mark lost in the bin would make a restored row look hand-made.
- Only the flow step "Add a row to a table" writes it (`ws_wtable_row_create()` from `includes/workspace/steps.php`). Rows that exist at the upgrade stay 0: they are never deleted with a submission.
- Shape: a step of its own in the open version with `install_add_column()` for both tables, a `…_ready()` probe before any read or write (as `via_message_id` has), run twice on a development database before the PR is ready.

Related: docs/memory/workflow/decisions-made-schema-81.md, docs/memory/workflow/decisions-made-product-289.md, docs/memory/workspace/workflow-tables.md, docs/memory/workspace/workflow-tables-bin.md
