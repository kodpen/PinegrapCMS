---
name: workspace-board-file-drop
description: A file dropped on a card of a channel's Board or My Tasks' Board (#15180): which drags and cards take it, the ring and cover place, the upload, the cover, "Undo"
---

## Which drags does a card take?
- Only files dragged from the computer (`dataTransfer.types` holds "Files", `PGWsTaskCover.dropTakes()`). A card being moved (`self.drag`) keeps the columns' drop places; files never show them.
- Only in the Board tab's "Board" view. "List" and "Timeline" keep the channel's drop into the message box (`bindDrop()` in workspace.js), which skips the Board view through `PGWsChannelBoard.takesFiles()`. Before BE2 that overlay covered the Board too and a drop opened the Messages tab.

## Which cards take a drop?
- `PGWsTaskCover.dropCard()`: a task card of a channel's Board or My Tasks' the reader may change (`can_edit`) in a channel they may write to (`can_post`), not while its last drop is on its way. A workflow table's row cards and a phone (under 768 px) take none.
- A source board (`mountSource()`) takes files only with `files: true` (My Tasks, #17868). It mixes channels: a card whose task is in no channel takes none (nowhere to post the file), and a channel the reader may not write to is refused by the server, said in a toast.
- Over anything else on the tab the pointer shows "not allowed" and a drop does nothing, so the browser never opens the file.

## What does the card show?
- A 2 px primary ring inside the border (`.ws-cb-file-over`). A picture among the dragged types (`dragPicture()`; SVG is not one) shows the cover place, "Drop to make it the cover", at the top; over a cover shown, its picture dimmed to 45 % under the place. Another file shows a foot line, "Drop to add the file".
- After the drop: the picture at once in the cover's place at 55 % with a 4 px bar, or the foot line with the bar. A refusal takes it away (the cover shown comes back) and says why in a toast.

## How is it sent?
- `PGWsTaskCover.drop()` (`workspace_task_cover.js`), the same parts as "Add a cover…": each file through `ws_attach` with the task's tag, then one `ws_task_save` with `add_files`, every new id (`workspace-task-files-adding.md`); the first picture sent is chosen with `ws_task_cover`. Files too large are refused one by one before sending.
- A file the store refuses (`ws_attach`) leaves the others going; the ones sent are tagged and the refusal is said as "name: the store's sentence". Before, the drop stopped there and the files already posted in the channel were never tagged on the task.
- Toasts: "Cover added to T-139" with "Undo" for 6 seconds; "File added to T-139" / "Files added to T-139" when no picture came, the cover unchanged.

## What does "Undo" do?
- Puts back what the card showed before the drop (`undoValue()`, from the task read before it) through `ws_task_cover` with `restore` (`ws_task_cover_restore()`, checked by `ws_task_cover_check()` as the API route checks it).
- That is the stored choice (a chosen picture, 0 or -1); -1 when no cover showed, since 0 would show the dropped picture as the first one; 0 for a stored picture no longer tagged, which the check refuses.
- The files stay on the task. Before BE2 the panel action could only press a picture, so 0 could not be put back.
- A task whose card showed a tagged product's picture gets 0 back, which shows the dropped picture: no stored value brings the product's picture back while a file picture is tagged.

## Where is it tested?
- `tests/workspace_task_cover_menu_test.php`: the drags taken, the cards, the plan of a drop, what Undo stores, the toast's words and the places.

Related: docs/memory/workspace/workspace-board-card-menu.md, docs/memory/workspace/workspace-task-files-cover.md, docs/memory/workspace/workspace-board-overview.md
