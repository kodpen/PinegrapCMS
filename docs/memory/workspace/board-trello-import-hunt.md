---
name: board-trello-import-hunt
description: Hunt of the Workspace board's Trello import (plan workspace-board-depth BD6): what it fixed, what read clean, what was left
---

## What was the area?
- The reader `includes/workspace/board_import_trello.php`, the stage and preview `board_import.php`, the write `board_import_write.php`, the endpoint `workspace_board_import.php` and the dialog `assets/js/workspace_board_import.js` (`workspace-board-import-trello.md`, `workspace-board-import-write.md`).

## What did it fix?
- A comment written today or yesterday became a task note headed "14:22" or "Yesterday 14:22" (`ws_time_label()`), words kept for good and wrong a day later. `ws_board_import_comment_when()` writes `d.m.Y H:i`.
- A Trello comment longer than a task note takes (`WS_TASK_NOTE_MAX`, 4000) was refused by `ws_task_note_clean()` and lost without a word. `ws_board_import_comment_text()` cuts the words to fit, writer and date counted, the cut marked with "…".
- Labels "İADE" and "iade" (or "IŞIK" and "ışık") were two labels to the reader (`mb_strtolower()` alone) but one name to the channel, so the second was refused as taken, counted under "Labels that could not be made", and its cards lost it. The reader folds with `ws_label_names_same()`; its cards take the first label.
- The "Check" state's list rows counted the list's archived cards, though an archived card is left out or goes to "Cancelled", never to its list. `ws_board_import_preview_rows()` counts open cards only; the switch keeps its own count.

## What read clean?
- The stage: token shape checked before any path, bound to the user and the session, swept after a day, written whole; the session lock let go before a large file is read.
- The token check on both bodies, member-only access, the 20 MB, 2000-card and 12-list limits, the 12-column count with Cancelled always in it, "Cancelled" never a list's choice, a board member only to someone the importer may give tasks to.
- Text: control characters stripped, `<@user:12>` untagged, link addresses only http(s), brackets of file names defused; the dialog builds every text with `textContent`.
- The batch: the place moves before a card is written, `finish` refused until every card is written.

## What was left?
- After a failed batch the dialog goes back to "Check" with selects that look editable, while "Import" goes on with the first choices, and "Cancel" drops the stage of a half-written channel with no summary line. Not changed: a screen change past a hunt's reach; left for the board step that next opens the dialog.
- The "Importing" bar starts at "0 of n" with archived cards counted until the first answer: a flash, not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-board-import-trello.md, docs/memory/workspace/workspace-board-import-write.md
