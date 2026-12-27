---
name: open-screen-follows-assistant
description: An open panel list or edit screen shows what an assistant just changed: the event of kind and id, rows drawn again in place, a form's fields filled or the line "This record has changed." with "Reload"
module: assistant_panel, list_table
---

## What is the rule?
- Owner (2026-12-26): an open screen shows what the assistant just changed. Before, the Products list and Edit Product went on showing the old price until the page was reloaded (#21609).
- How a further screen joins, and which are left: `open-screen-join.md`.

## Who tells the page?
- Any decided card: Apply, "Apply all", a change applied under a leave as it came, Undo, a bulk change once its last slice ran, a design proposal, an "Undo this run". `pgAssistantCards.told()` compares the cards before and after and calls `window.pgRecordsChanged()` once.
- A card applied or taken back in the last ten minutes carries `changed`: kind, id, and `gone` for a deletion or the undo of a new record; never a value (`includes/workspace/change_open_records.php`). A card whose record the reader may not see carries none. A variant set and a product group name their products too.
- The Assistant column is part of the panel page, the Workspace included. Another tab of the same browser hears it over a BroadcastChannel named by the site's path, no request; one in the background reads once it is looked at. That is how a channel's card in the Workspace (`ws_action_changed()`) and the Studio's Assistant tab reach an open list.
- Another person's screen, browser or device hears nothing; its save still leaves the change alone.

## What does a list do?
- `Driver.prototype.again()` asks `list_table_rows` with `ids` and `whole` for the rows on screen: `pg_list_table_again_answer()` holds the batch's own query to those ids, so rights, filter, columns and cells are the list's. Forty changes are one request (500 rows at most each); none when no row of theirs is drawn. A list printed whole reads its own page again. An agenda or a month: whole.
- Sort, search, selection, details and scroll stay. A row no longer in the answer keeps its place with the pill "Changed"; a deleted one says "Deleted"; a row somebody types in is only marked.

## What does an edit screen do?
- Nothing typed: the page is read once more, compared with what the server first drew, and the differences are written by each field's own setter (`pgAssistantFill.put()`), so money and dates come as the server writes them and previews and totals follow. The hidden opened values (`*_was`, `opened_values`) follow last, so the next save writes nothing over.
- Something typed (`pgFormKeeper.changed()`, the same rule as the question on leaving), a window open, or a form back from a refused save: nothing is written; the line stands above the form. The save then keeps both sides by the screen's own guard (`core/form-left-open-hunt.md`).
- A screen that cannot follow in place writes nothing at all and shows the line: a field more or less, other data for its inline scripts, another window, a hidden value a script may keep. Edit Product with "Submit Form" fields is such a one: its script draws rows the server's page does not have.
- View Order exchanges its head and its cards whole (`data-pg-records-part`); a refund window that would say another amount brings the line.

- A deleted or binned record: the line says so and the submit buttons and an empty save bar go. The server refuses a save of a binned product and of a deleted contact; a page in the Recycle Bin may still be saved there.

## What was met on the way?
- The question on leaving missed a field that names a form standing empty elsewhere (`form="staff_note_form"`, the order's staff note); `shown()` in `pg_form_keeper.js` counts such fields now.

## What does not follow?
- What a change does to other records: the stock of the products of a cancelled order, the order of a return.

Tests: `tests/open_screen_follows_test.php`. Related: docs/memory/ui/list-table-driver.md, docs/memory/ui/assistant-panel-cards-all.md, docs/memory/workspace/assistant-screen-fill-writer.md
