---
name: write-note-window
description: The channel's "Write a note" window (Insert › "Document") under the document head (BW5): name in place of the Title field, split button in the head, no foot, closing rule, faults left
---

## What does the window hold?
- Since #16232, `write()` in `assets/js/workspace_channel_notes.js` builds `pgDocHead.build()` into `headWindow()`, as a channel note's Edit window does (`note-document-head.md`): the amber `bi-journal-text` tile (label "Write a note"), the name, the state, Undo and Redo, the split button, Close. On a phone the head's own rule: Back, the state as a dot, Undo and Redo in ⋯.
- The body is the writing box alone: `writingBox(…, null, …, true)` draws no Title field and leaves Undo and Redo off its row. No foot, no "Cancel".
- Without `window.pgDocHead` the window keeps its framed look: header "Write a note", the Title field, the row's Undo, "Cancel" and the split button in the foot.

## How is the note named?
- The head's name is "Untitled note" until renamed in place (`nameMax` 200, the title's limit); the rename is the note's title. An empty title is still refused: "Write a title." shows over the writing box and the head's name opens for writing; a rename hides the line.

## Where is the main button?
- `sendButton(kit, hooks, below)` builds it once for both looks; in the head it is `main: {node}`, `pg-button-sm`, its arrow's menu opening below it. Words and behaviour: `channel-note-send-as-word.md`. It never asks.

## When does closing ask?
- The Edit window's rule and words: unsaved from the first change on (a key in the box, a block a tool puts in, a rename), the head says "Unsaved changes"; Close, Back, Escape or a press outside then ask "Close without saving? The changes to this note are lost." (`cn_close_unsaved`, "Discard the changes"). Unchanged, it closes at once. While a send runs the state says "Saving…".

## What faults were seen and left?
- 1440 px and 390 px: the writing box has no bottom edge. `.ws-nb-tools` has `margin-top: -.25rem` and a solid background, so it covers the box's last 4 px (border and focus ring). Left because `backend.src.css` was held by another open PR.
- 390 px: the writing box's placeholder is drawn on one line and cut with an ellipsis; the wrapped tool row starts its second line with a group divider.

## How is it tested?
- `tests/workspace_note_head_test.php` (`test_workspace_note_head_channel_write`), `tests/workspace_windows_unsaved_test.php`, `tests/workspace_channel_notes_js_test.php` (`test_workspace_channel_notes_js_send_as_word`).

Related: docs/memory/workspace/workspace-block-windows.md, docs/memory/workspace/note-document-head.md, docs/memory/workspace/channel-note-send-as-word.md
