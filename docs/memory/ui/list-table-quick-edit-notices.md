---
name: list-table-quick-edit-notices
description: What a quick edit's save says beside the cell (notice, notice_html), and how a value applied to the selected rows gives one toast for all of them (notice_ids)
---

## What can a save say beside the cell?
- `notice`: plain text, a toast that goes by itself. `notice_html`: the server's own markup with links, a warning toast that stays until it is closed.

## What does "apply to the selected rows" show?
- One toast for all the rows, the last answer's. Each request sends `notice_ids`, the records told so far (empty with the first row; a single cell sends no such field). The endpoint answers with a sentence for all of them and the ids it is about as `notice_ids`.
- An endpoint that answers no `notice_ids` shows nothing after an apply, and an undo never shows any.
- The products list does it for a price (`commerce/price-change-names-subscriptions.md`) and for a product switched off. Before (PR #20817), an apply said neither.
- The script is in the bundle `pg_list_table.min.js`: a change is seen in a sandbox only after `php tools/build_js.php`.

Related: docs/memory/ui/list-table-quick-edit.md, docs/memory/commerce/product-off-sale-goes-on.md
