---
name: block-windows-screens
description: Plan block-windows, BW1, BW2, BW5 and BW7 in words: the frame, the Checklist and Code block windows, the Calculation window, the channel's "Write a note" window, the note windows' writing box
---

## The frame (BW1)
- A `dialog.dialog.ws-designer.sm-down:dialog-fullscreen` (the table `dialog-xl`, the others `dialog-lg`) whose first child is the head's root and whose second is `div.dialog-body`. No `dialog-header`, no `dialog-footer`, no "Cancel": the window closes by its Close.
- The head is `pgDocHead.build()`: `kind`, `name` (with `rename` where the block has a title, text only where it has none), `meta`, `state`, `undo` where the window has a history, `main`, `close`. On a phone the head's own rule draws it: Back for Close, 48 px, the state as a dot, Undo and Redo in the menu.
- The main button: "Add to the note" from My Notes, "Add to the message" from a writing box, "Update" for a block opened again, with `gate` so it is dim until something changed. It never asks.
- The state shows "Unsaved changes" from the first change on: the same mark the closing question reads ("Close without saving?", "Cancel", "Discard the changes"). Unchanged, the window closes at once.
- Escape in an open menu or in a cell being written does not reach the window.

## Checklist and Code block (BW1)
- Not drawn; their body stays as it is. Checklist: tile `bi-ui-checks`, `pg-tone-blue`, the name "Checklist" as text, the item count as meta. Code block: tile `bi-code-slash`, `pg-tone-gray`, the name "Code block" as text. Neither has Undo and Redo in the head.

## Calculation (BW2, board 5)
- Head: tile `bi-calculator`, `pg-tone-violet`; the name in place of the "Title" field, which goes (empty: "Untitled calculation"); the count of lines as meta; Undo and Redo walk the writing area's history, the same one Ctrl+Z walks; the main button; Close.
- The tool row is one line in the window's width and wraps only on a phone: "Template", "Functions", the operation buttons, then "Group", "Hide", "Blank line" and "Remark" as icon buttons (`pg-icon-button pg-icon-button-sm`) with their names as tooltip and `aria-label`, then "Decimals" and "Unit". Today "Remark" drops to a second line.
- The three-line paragraph above the area moves into a status line at the foot (`div.office-note.office-status`, at most 8em high, scrolling inside). The area, "Names" and the preview move up; nothing else in the body changes.

## The channel's "Write a note" window (BW5, board 6)
- Insert › "Document" in a channel. The window is built by `headWindow()`, as a channel note's Edit window already is: tile `bi-journal-text`, `pg-tone-amber`; the name in place of the "Title" field (empty: "Untitled note"); the state; Undo and Redo of the writing box in the head, so the two leave the box's tool row.
- The split main button moves from the foot into the head as `main: {node}`: "Save as a note" and its arrow with the other ways ("Send as Word"). Words and behaviour as today (`workspace/channel-note-send-as-word.md`); the foot goes.
- The closing question is the Edit window's own rule and words.

## The note windows' writing box (BW7)
- The box of "Write a note" and of a channel note's Edit window (`ws-nb-editor ws-cn-editor`), the faults seen and left in `workspace/write-note-window.md`. CSS only.
- The tool row under the field no longer covers the field's bottom edge and focus ring: `.ws-nb-tools` is drawn for a row above the text (`margin-top: -.25rem`, a solid ground).
- Wrapped, no line of the row starts with a group divider.
- A writing field's placeholder (`.ws-rich-field`) wraps to the field's width; one line with an ellipsis stays the rule of the channel's writing box and of a cell.
- Opened in both windows and in My Notes' editor, which shares the rules: both themes, 1440 and 390 px.

Related: docs/memory/plans/block-windows.md, docs/memory/plans/block-windows-table.md, docs/memory/workspace/block-windows-drawing.md
