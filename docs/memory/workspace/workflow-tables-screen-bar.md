---
name: workflow-tables-screen-bar
description: A Data table's head (workspace_wtables.php?id=N, #12057, document head #12300): no Back, tile, name, row count, state, Table/Board and Filter in the slot, Share, New row, ⋯; the side cards as drawers
---

## What does the top of a table's page hold?
- The shared document head (`ui/document-head.md`, code `ui/document-head-part.md`), since #12300 in place of the Workspace bar. `ws_wtable_screen_bar()` (`includes/workspace/wtable_screen_bar.php`) prints the host `.ws-wt-head[data-ws-wt-head]` (options from `ws_wtable_screen_head_options()` as JSON) holding the slot, the hidden rows of "⋯" and the New row link; `assets/js/pg_wtable_head.js` builds the head from it with `pgDocHead.build()`.
- Order: the teal `bi-table` tile, the table's name, "N rows", the state; slot Table/Board/Calendar/Gallery (`pg-seg` links, once there are two views) and "Filter" (every view, Board too, #16037; once the table has columns); "Share"; "New row" (filled main button); "⋯". The panel's top bar heading says "Data"; the browser title keeps the table's name.
- No Back in the head (#12408): the shell's arrow ("All tables") and the breadcrumb "Data › <name>" are the way back, on the phone too (`ui/back-arrow-no-copies.md`).
- `pg_wtable_head.js`: Pinegrap Artifacts file; `wtable_screen_bar.php` MIT (`core/artifacts-family-licence.md`).

## How does each part act?
- The name renames in place for whoever has the "Name and description" drawer (`#ws_wt_name`): the head writes the field and submits that form, so the save and its refusals are unchanged.
- "New row" clicks the hidden `a.ws-wt-head-new` (`…#ws-wt-row-form`): the screen's handler opens the row drawer in place, or the link goes to the table view.
- "Share" runs the "Shares" entry (drawer `ws-wt-shares`); it is not in "⋯".
- State: a save's success toast without a link is shown as "Saved" instead (`ws_wtable_screen_head_toasts()` drops it); the first refusal makes "Could not save" with its words as tooltip, and its toast stays, as do warnings and a notice with a link. A POST form submitted on the page sets "Saving…".

## What does "Filter" hold?
- The query bar (`ws_wtable_screen_query_bar()`, `workflow-tables-query.md`) in a server-drawn box `#ws-wt-filter-box` under the button, opening to its right: a line per condition, the join, Sort by; foot Clear, Close, Apply. Still a GET form.
- The count is `ws_wtable_screen_query_count()`; the tags under the head are `ws_wtable_screen_query_tags()`, each "×" a link keeping the rest and the totals switch. A refused query is a warning line under the head.
- Enter or a click opens it; Escape, Close or a click outside (not a select2 or date picker) closes it. Narrow: `workflow-tables-table-phone.md`.

## What is in "⋯"?
- `ws_wtable_screen_menu()` prints the entries hidden (`ul.ws-wt-head-rows`); the script reads them in order and runs one by clicking it (a drawer or dialog through `pgUI`), so `.ws-wt-action` posts, `[data-ws-wt-canvas]` and the downloads keep their handlers. An entry's `key` (`download`, `delete`, `share`) puts it in the head's place of that name; a header's words lead its rows ("Show on a canvas: As a chart").
- Rows: Show on a canvas (As a chart, As a table), Run from table, Import, Columns, Belongs to, Name and description, Deleted rows (N); then Download (`workflow-tables-export.md`); Delete table (red, managers only) last. An entry appears only when the screen offered its card or button before.

## Where did the side cards go?
- Each is a drawer (`ws_wtable_screen_drawer()`, `dialog.drawer.drawer-end.ws-wt-drawer`, 32 rem) keeping the card's anchor as its id: `ws-wt-columns`, `ws-wt-shares`, `ws-wt-home`, `ws-wt-details`, `ws-wt-import-rows`, `ws-wt-deleted-rows`. The script opens the drawer the address's hash names.

## What does an empty rows card show?
- The Workspace empty screen (`ws_wtable_screen_rows_empty()`, #12404); no column yet gives a writer "New column".

## What pins it?
- `tests/workspace_wtable_screen_bar_test.php` (no `back` in the options too).
