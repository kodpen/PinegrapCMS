---
name: board-cards-hunt
description: The bug hunt of a Board card's "⋯" menu, cover box, labels from the card, a file dropped on a card and the first labels (2026-12-12): three faults fixed, what read clean
---

## What did the hunt read?
- `assets/js/workspace_task_cover.js`, `workspace_task_labels.js`, the card parts of `workspace_board_channel.js` (`moreButton()`, the file drop), `taskMenu()` in `workspace.js`, `ws_task_cover_*` in `includes/fn/ws_task_files.php`, `ws_attach` and the label checks in `includes/workspace/labels.php`.
- On a sandbox at 1440 and 390 px, light and dark: a channel with no label (the first set, "Make labels" under "By label"), the longest title, an urgent card, a task with one picture (cover box), a picture dropped on a card and its "Undo".

## What did it fix?
- "Undo" after a picture dropped on a card that showed no cover left the cover: it stored 0, which shows the first picture, now the dropped one. It now puts back what the card showed (`workspace-board-file-drop.md`).
- A file refused among several dropped stopped the drop: the files sent before it stayed posted in the channel, untagged on the task. The others now go on and are tagged; the refusal names the file.
- "Add all six" after a press that failed part way sent the made labels again and was refused as "A label of the same place already has this name." for good; it now skips them (`workspace-task-labels-starter.md`).
- Tests: `tests/workspace_task_cover_menu_test.php`, `tests/workspace_label_starter_test.php`.

## What read clean?
- The "⋯" (hidden at rest, kept room, under the button), the rows "Select a cover…" / "Change the cover…" and "Labels…" only for `can_edit`, the cover box placed over the card when there is no room below, the floating picker and its phone sheet, Esc and a press outside.
- "No cover" in the box: it only shows for a task with a picture file, so a product's picture never stands in it.
- The drop's ring, cover place and foot line; a card being moved never takes files; "Make labels" hidden once a label exists.

Related: docs/memory/workspace/workspace-board-card-menu.md, docs/memory/workspace/workspace-board-file-drop.md, docs/memory/workspace/workspace-task-labels-starter.md, docs/memory/workspace/board-view-hunt.md
