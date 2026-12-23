---
name: explorer-upload-sent-again
description: File Manager: an upload whose answer was lost and that is sent again is one file (send_key), what a 503 is told as, Undo of a delete shows the restore's answer, Undo of a move names only what moved
---

## What happens when an upload's answer is lost?
- `sendUpload()` in `view_folders.php` sends `explorer_upload` under a `send_key` (`PGWsSendKey.keeper()`), once more by itself after 1.5 s, and under the same key when the person sends the same file into the same folder within ten minutes. `pg_panel_sent_once()` gives the first answer: one file, no `name[1]` (#18266).
- The same file is: folder, name, size, change time and the window's options. After a reload of the page the key is gone, so the notice still says to look in the folder first.
- `pg_explorer_upload_store()` returns its answer and never calls `respond()`: an answer sent past `pg_panel_sent_once()` would not be kept. A refusal is not kept, so the upload can be tried again.
- A folder of a dropped tree has no key: dropped again, the tree makes a second folder.

## What is a 503 told as?
- "The site is busy right now. Look whether this was carried out, then try again in a few seconds." (`failedText()`), for a request with no failure handler of its own and for an Undo or Redo step.
- An upload's own answer can come as a 503, when the connection was lost at its end: it says whether the file was stored, so it is shown as any answer (`uploadAnswerUnder503()`). The server's general busy answer (`error: database_unavailable`) counts as a lost one.

## What does Undo say and send?
- Undo of a delete, and Redo of a restore, show the restore's own answer (`restoreToast()`): what came back, renamed or put elsewhere. The Catalog Manager too.
- `explorer_move` answers `moved_items` (kind, id); `itemsMoved()` keeps only those for Undo and Redo. A move of a part is a warning.

Related: docs/memory/ui/explorer-answers-told.md, docs/memory/workspace/panel-write-sent-again.md, tests/explorer_answers_told_test.php
