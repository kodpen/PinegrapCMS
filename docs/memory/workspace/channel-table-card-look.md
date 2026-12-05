---
name: channel-table-card-look
description: How a channel Data table's card is drawn in the conversation (OT2, workspace_table_card.js): head, rows, empty, binned, gone, foot, menu, where each button goes
---
## Where is the card drawn?
- `assets/js/workspace_table_card.js` (`window.PGWsTableCard`, in the workspace bundle before `workspace.js`); `tableCardNode()` in workspace.js calls `card()` with the screen's menu (`ctxMenu()`), `copyText()` and `absoluteUrl()`. Rules in `assets/css/backend_ws_table_card.src.css` (a source of backend.min.css: backend.src.css was held by an open PR). Texts `ws_wtable_card_js_strings()` (`tc_*`). Tests `tests/workspace_table_card_js_test.php`.
- Look A's plain card (`pg-card ws-tc-card`), as wide as the message column. Head: the Data tile (`pg-icon-tile pg-tone-teal`, `bi-table`), the name linking to the table, a quiet small "Open table" (`lang('Open')` is "Açık" in Turkish; its icon only under 576 px) and ⋯. Body: a small table of the four columns and three rows, a status as a `pg-pill` in its hex colour (`chipColor()`, grey without one), "+N columns" at the head line's end; it scrolls sideways inside `.ws-tc-scroll`.
- Empty: "No rows yet." and a quiet "New row" for who may write, when the table has a column (`mayAddRow()`: with none the table screen has no row drawer). Foot: "14 rows · Changed by Ayşe · 5 minutes ago" (`footWords()`, `agoWords()` in the browser from `changed_at`; past a week the date).
- Menu (`menuItems()`): Open, New row (`mayAddRow()`), Download as Excel, Copy link; none for a binned or deleted table.

## Where do its buttons go?
- Open and the name: `card.url` (`workspace_wtables.php?id=N`). New row: `…#ws-wt-row-form`, the screen's empty row drawer (`workflow-tables-grid-drawer.md`). Download as Excel: `…&download=xlsx` (`workflow-tables-export.md`). Copy link: the address made absolute.
- Binned: "This table is in the bin."; for a manager (`can_restore`) "Restore" goes to `?view=deleted`, where the table is restored (no Workspace action restores a table). Deleted for good: the tile and "This table was deleted." only.
- The card is not given to highlights or translation (its words are not the message's text).

Related: docs/memory/workspace/channel-table-card.md, docs/memory/workspace/channel-table-card-drawing.md, docs/memory/workspace/workflow-tables-export.md, docs/memory/workspace/workflow-tables-grid-drawer.md
