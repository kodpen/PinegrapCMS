---
name: canvas-presentations-hunt
description: Bug hunt of Canvas presentations (#15018): Present's bar and options, Slides outside the editor; what was fixed, what read clean, what was left
module: image_editor
---

## What did the hunt fix? (#15018, 2026-12-11)
- Quick Look under 576 px: the folder arrows lay over the Slides thumbnails; they go to the stage's foot (`canvas-slides-preview.md`).
- A channel's Preview: the Slides view had no margin, its head against the dialog's edge (`canvas-slides-preview.md`).
- The editor's Present on a phone: closing dropped the focus to the page's body; it goes to the head's menu button (`ui/image-editor-present-bar.md`).

## What was opened as an issue?
- #15019: a presentation saved as .pptx (the default save) plays outside the editor without its `doc.present` options; which door may answer the kept document for a .pptx is the architect's call (`ui/canvas-presentation-doors.md`).

## What read clean?
- Model: `presentOptions()`/`Set()`, `presentStay()`, `presentNext()`, `presentPlayFrom()`, `presentAutoStart()`, `presentKey()`, `presentGesture()`, `presentGo()`; the validator `pg_image_edit_present_valid()`.
- The editor's Present: keys, Tab round the bar and card, Escape closing the card first, play and pause keeping what is done of a stay, the card at 1,440 and 390 px, light and dark, under reduced motion.
- Slides outside the editor: the File Manager's window, Quick Look and a channel card (pill, Present, Preview) with canvases of 1, 2 and 5 scenes and a 100-character scene name; auto start, 5 s stays and the stop at the end without loop; the doors `explorer_file_get` and `explorer_office_preview` (`canvas: 1`).

## What was left, and why?
- At 1,440 px the file window shows "Edit in Artifact Canvas" twice, the window's head and the Slides head: both open the same editor; a look question, not a fault.
- The editor's "Press Esc to exit" hint also shows on a phone for its three seconds; wording, not a fault.
- The joined card's Preview (`file.joined`) passes no Edit in Artifact Canvas to its Slides: not checked against the joined card's own rules (`workspace/canvas-card.md`).

Related: docs/memory/platform/canvas-slides-preview.md, docs/memory/ui/image-editor-present-bar.md, docs/memory/ui/canvas-presentation-doors.md
