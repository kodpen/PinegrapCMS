---
name: read-not-tried-hunt
description: Bug hunt on a sandbox of what two hunts of 2026-12-29 only read: requests that fail or answer late in the Workspace, the assistant and the image editor, and runs and Undo of bulk cards (#23528)
---

## What does the hunt cover?
- The places the hunts of PR #23505 and PR #23520 name as read and not tried, each tried on a sandbox (2026-12-29, PR #23528): the request cut off, a 500, a page instead of JSON, a refusal, an answer after the person moved on; a bulk run killed in the middle, and Undo.

## What was mended in the Workspace?
- "Bring to a channel" of a meeting note: the rows of a channel picked before came late, were drawn under the new one's and were handed over though unticked. Only the channel picked last is drawn; a failure says why and offers "Try again".
- Inbox, archived channels, private channels' audit list, scheduled messages: a failure left grey lines or an empty place. `listFailed()` in `workspace.js` writes the error in the list's place. Archived and audit opened twice on a slow line listed each channel twice.
- New task: fields that did not come are said in their place (`newFieldsLoad()`).
- A flow's variable that was not saved said nothing.
- Saved replies: one failure hid them until the page was loaded again; they are asked again after 5 seconds.
- A difference that did not come was told as a change that is gone (`loadDiff()`).
- Mail list: a late answer of an earlier filter took the place of the newer one (`listTurn` in `workspace_mail.js`).
- The assistant's earlier talk: a failure is said under its button.

## What was mended in the image editor?
- A failed read was kept as the answer until the editor was opened again: a data layer's rows, a clip, a sound, the base picture of a language. It is let go and asked again.
- "Save as template" and an upload that got no answer say so in the product's words.

## What was mended in bulk cards?
- Undo by a person who may change only some of the rows closed the card, so nobody could undo the rest. Their rows go back, the others stay applied and the card keeps its Undo for whoever may.
- The account that pressed "Apply" deleted in the middle of the run: the card failed with "Invalid request." and no word of what was written. With rows written it ends applied, the rest left out, and can be undone (`ws_bulk_work_stopped()`).

## What was tried and found right?
- A run killed (SIGKILL) and carried on: 30 rows, none twice, the one it died in told as not known. Undo of labels, of a board column, and of made plan items, one of them changed since.
- Message search, order of the channels, 3D drawings, the table grid.
- At 390 px: Leave, the summary, the channel's settings and its menu with a 500: told, the typed words stay.

## What is no fault here?
- After "Close" of a card with rows waiting, the heading keeps the number proposed; the line under it says how many were written and left out.

## What was left?
- The Languages button of the image editor stays hidden when the languages did not come at opening, until it is opened again.
- Tried in tests only, not in a browser: the replies drawer, the difference, the earlier talk, a long upload, a late answer of the scheduled list.

Tests: `failed_read_told_test.php`, `workspace_bulk_undo_test.php`.

Related: docs/memory/ui/request-fails-second-half-hunt.md, docs/memory/workspace/bulk-cards-unread-hunt.md, docs/memory/workspace/assistant-bulk-cards-hunt.md
