---
name: document-head-slot-in-menu
description: On a phone a window's slot controls stand in the document head's ⋯ menu: which press closes the menu, which keeps it open, where the focus goes, whose the keys are (issue #17471)
module: doc_head
---

## Which slot control closes the "…" menu?
- Under 640 px `openMenu()` (`assets/js/pg_doc_head.js`) moves the caller's slot into the menu. `pgDocHead.slotCloses(target, box)` decides on a press: a button or a link that acts closes it, as the menu's own rows do. Artifact Canvas: Versions, Data, Languages, Present and the rows of Import's own menu; the file window: Rotate, Artifact Canvas, the design editor; Workspace file preview: Save as data; a Data table from 576 px: Table, Board, Gallery.
- It stays open for what works inside it: a field or its label, a switch, checkbox, radio or option role, a button carrying `aria-expanded` (it opens its popover there: Import, "Filter"), anything in a `role="dialog"` of the slot (the Filter box), a control that is off (`disabled`, `aria-disabled="true"`).
- So a new slot button that opens its own popover inside the slot must carry `aria-expanded`, "false" while shut; one that opens a drawer or a dialog elsewhere must not (`aria-haspopup` alone does not keep the menu open).
- The box is the menu's holder, not the slot: a slot may be one bare button (Save as data).

## Where does the focus go?
- The menu closes before the control's own handler (a capturing listener) and the focus goes to "…": a dialog that remembers what had the focus comes back to a button that can be seen.
- A window that hands the focus back to the slot control by name (the canvas's `confirmReturn` for Data and Languages) meets it hidden with the slot on a phone; `handFocusOn()` sends that `focus()` to "…". While the slot shows, the control takes it as ever.

## Whose are the keys?
- Escape while a popover of the slot is open is the popover's: its window's handler closes it, the next Escape closes "…". Arrow keys in a field of the slot stay the field's.

## What was the symptom?
- Issue #17471: on a phone the canvas's Versions drawer opened with "…" still open over the picture; Data, Languages and Present did the same. Escape in Import's menu closed "…" and left Import open in it for the next time.

## What is left?
- On a phone Import's own menu is cut off by the "…" menu's scroll box (390 px, light and dark): its rows cannot be read. The rule belongs in `pg_image_editor.src.css`.

Tests: `tests/doc_head_test.php`. Related: docs/memory/ui/document-head-part.md, docs/memory/ui/image-editor-head.md
