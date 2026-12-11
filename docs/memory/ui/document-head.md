---
name: document-head
description: The document head rule: one head for a note, a Data table, the Artifact Canvas, the file window and the view windows; its order, state, main button, ⋯ menu, phone, each window's file
---

## Which windows share one head?
- Owner (2026-11-28, `workflow/decisions-made-product-120.md`): the windows of a note, a table, a canvas, a Word and an Excel file share one head; their bodies stay apart. Built by #12284 (the part) to #12338 (the view windows).
- One part, `pgDocHead.build()` (`document-head-part.md`), filled by each window: My Notes and a channel note's Edit window (`workspace/note-document-head.md`), a Data table's page (`workspace/workflow-tables-screen-bar.md`), the Artifact Canvas (`image-editor-head.md`), the File Manager file window (`explorer-file-window-head.md`), Quick Look and a channel's Preview (`view-windows-head.md`).
- The flow canvas, the code editor and the designer are not of the family and keep their heads.

## What does the head never do?
- Give a window a new ability: no Share where there was none, no Undo for a table, no saving by itself where Save is pressed, no rename where the name could not change (the canvas).
- Each window keeps its body, its tool or format bar and its own save code. The canvas's Save split button and its menu stay (`image-editor-send.md`). A note keeps its large title field (`workspace/workspace-note-page.md`).
- A new head of such a window is built with the part, never drawn by hand.

## In which order does it hold its parts?
- One row 52 px high, line under it (46 px on My Notes). Identity: Back (only where nothing else leads back, `document-head-back.md`), the kind's tile in its tone, the name, the meta, the state. History: Undo and Redo, only where the body has them. Slot: at most five of the kind's own controls.
- Acts at the right end: faces, "Share", Download (view windows), the main button, ⋯, grow or Full screen, Close. Drawn dark and light in `ui/document-head-drawing/head.html` (removed once built; in git at `592ad1f18a`).

## What are the name and the state?
- The name is text; who may rename clicks it and types in place (Enter or leaving keeps, Esc restores). The file window sends the new name with Save; a table submits its name form; a note sets its title.
- The state: "Saving…", "Saved" (a note adds "· 2 min ago"), "Unsaved changes", "Could not save" (the reason as tooltip). A view-only window shows none. It replaces a "Saved" toast and the foot's "You have unsaved changes." line.

## What is the main button?
- "Save", filled, at 45 % strength until something changed, where the person saves by hand (file window, channel note's Edit, a channel's Preview). "New row" on a table. The canvas's split button. A view window's edit door ("Edit"), quiet. A note has none.
- No window keeps a foot with Save. Close, Escape or a press outside with unsaved changes ask in the look's confirm dialog, never `window.confirm`.

## What does ⋯ hold?
- Groups in this order, a line between, a row the kind lacks not drawn: Open in a new tab, Full screen; Copy link, Send to a channel; Download, Export…, Print; Versions; the kind's own rows; Help, Delete in rose last.
- A menu of one row is that row's icon button (the canvas's Help). A button of before that is neither the main act nor in the slot goes into ⋯.

## How does it look on a phone? (under 640 px)
- 48 px: Back in place of Close, the name, the state's dot (words as tooltip), the main button, ⋯. Undo and Redo are the menu's first rows; the slot, Share and Download follow there.

## What is still open?
- The Office view's sheet tabs and a presentation's "Present" stay in the view's body, not the slot (`view-windows-head.md`).
- One "New" menu and the conversions: after the launch (`platform/office-direction.md`). No screen shows the family's name, Pinegrap Artifacts (`workflow/decisions-made-product-121.md`).
