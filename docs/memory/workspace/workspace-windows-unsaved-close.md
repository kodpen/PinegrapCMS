---
name: workspace-windows-unsaved-close
description: The Workspace windows that make something (block windows, "Add a table", "Write a note") ask before a close drops a change (#16192): how each knows it changed, what never asks, the shared sentence
---

## Which windows ask before a close drops their work?
- The writing box's block windows built by `modal()` in `assets/js/workspace_editor.js`: "Design a table" (new and edited, My Notes and a channel message), "Calculation", "Design a checklist", "Share code".
- The channel's "Add a table" window (`open()` in `workspace_table_window.js`) and "Write a note" / Insert › "Document" (`write()` in `workspace_channel_notes.js`).
- A channel note's Edit window already did (`edit()`, `note-document-head.md`); these copy its pattern since #16192 (issue #16180).
- The form drawers of `offcanvas()` (New task, poll, event, mail, plan …) and a Data table's drawers, through the panel's keeper: `ui/form-keeper.md`.

## What happens on a close?
- The head's Close (Back on a phone; "Cancel" on the old frame without the head's script), Escape or a press outside fires the dialog's `hide`. While the window changed, `event.preventDefault()` keeps it and `PGWsKit.ask()` asks "Close without saving? What you changed in this window is lost." with "Discard the changes". A yes closes it; No or Escape keeps it with its contents.
- A window nobody changed closes at once, with no question.
- The window's own main button never asks: "Add to the message" / "Add to the note" / "Update" (`win.finish()` sets `leaving`), a size or "Create the table" (`closeThen()`), "Save as a note" / "Send as Word" (after the server answered).

## How does each window know it changed?
- A block window calls `win.guard(reader)` once drawn: the reader returns what the window would hand over, and `modal()` adds the "Title" field's value where the window has the field (`win.titleField`, set by `titled()`: Checklist, Code block, or any window without the head).
- The table and Calculation keep the title in the head's name; a rename runs `win.changed()` (`block-windows-frame.md`). The state is read when the window opens and again on each close; it asks only while they differ, so text typed and then removed is not a change.
- A pasted table (`pasteTable()`, `options.fresh`) is in no text yet, so it is unsaved from the start (`win.guard(reader, true)`): its main button is on and a close asks (#23292). A blank grid is not.
- The table's reader is `tableOut()`, the same text its main button writes (rows, columns, order, alignment, formulas). The checklist's counts every item, empty ones too, so an added, moved or ticked empty item is a change.
- "Add a table": the choice, Name, "Start with" and the samples box, read after `pick()`.
- "Write a note" under the document head: the Edit window's rule, unsaved from the first change on (a key in the box, a tool's block, a rename), asked with `cn_close_unsaved` (`write-note-window.md`). Without the head's script: a title or a text written, asked with `window_close_unsaved`.

## Which sentence, and where?
- `window_close_unsaved` and `window_close_discard` in `ws_editor_js_strings()` (`includes/workspace/screen.php`), one for all these windows; the note's own `cn_close_unsaved` stays with the Edit window and Write a note's head window.

## What keeps Escape from reaching the window?
- The editor's capturing `keydown` takes Escape while its cell menu or format bar is open (`modal()`'s neighbours in `workspace_editor.js`). The table's letter and number menu takes it too, and a cell being written in puts its old text back (`block-windows-table-window.md`). A chosen cell or the formula line takes no Escape of its own, so there Escape asks like a press outside.

## What checks it?
- `tests/workspace_windows_unsaved_test.php` (the wiring of each window), `tests/workspace_table_window_js_test.php` (`shown` set only once the close goes through).

Related: docs/memory/ui/document-head.md, docs/memory/workspace/channel-table-window.md, docs/memory/ui/dialog-result-after-close.md
