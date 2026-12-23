---
name: explorer-answers-told
description: What the File Manager and Catalog Manager say about a refused Undo step, a request refused for a stale token and an upload whose answer was lost; Undo of a drag out of the Recycle Bin
---

## What does Undo do after an item was dragged out of the Recycle Bin?
- It bins the item again (`explorer_recycle_delete`): `moveUndoGroups()` in `view_folders.php` puts items with `from_bin` into one group `{ bin: true }`. The move endpoint takes no item into the bin, so a move back was refused and yet told as "The last action was undone." (#18206).
- An item dragged out of a folder that lies in the bin comes back to the bin on its own, not into that folder.

## What is said when an Undo or Redo step is refused?
- `operationRequests(op)` lists an operation's requests, `runOperation()` sends them one after another and hands on `{ applied, refused, lost }`; `operationToast()` says it.
- All refused: the server's reason alone, in red, and nothing goes to the other stack. A part refused (`partial`, or the catalog's `skipped`): "The last action was undone only in part." and the reasons, as a warning.
- No answer: "The request failed. Please try again.", the listing is read again and the step stays on its stack, so Undo can be pressed again.
- A new kind of operation adds its requests to `operationRequests()`; none calls `api()` itself.

## Does a request of this screen renew a stale form token?
- Yes, every one: `api()` and the backup steps send through `sendPanelRequest()`, which asks `window.pgPanelToken` (`panel-stale-token-callers.md`). Save in the file window after an idle night goes through, and the typed text stays (#18253).
- `pg_token_ajax()` is not used here: it reads the answer as JSON only, while a listing needs an HTML error page handed on as it came, to draw its "Try again".

## What is said when an upload's answer is lost?
- `uploadAnswerLost()`: no status, a 5xx, or an answer that is not the endpoint's JSON. A 4xx did not arrive and is told as failed.
- One notice for the whole queue names the files and says that they may have arrived, with a Refresh button; the folder is read again, so a stored file is on the screen (#18266). The same for a folder of a dropped tree, the backup folder and a drawing saved as a picture.
- Sending the same file again still makes a second one, `name[1]`: the server cannot tell a second sending from a second file.

Related: docs/memory/ui/panel-stale-token-callers.md, docs/memory/ui/explorer-bin-toast.md, docs/memory/ui/explorer-upload-copy-rename-hunt.md, tests/explorer_answers_told_test.php
