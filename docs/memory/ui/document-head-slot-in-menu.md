---
name: document-head-slot-in-menu
description: On a phone a window's slot controls stand in the document head's ⋯ menu: which press closes it, which keeps it open, the focus, the keys, how Import's menu shows there (issue #17471)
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

## How does a popover of the slot show inside the menu?
- The "…" menu is a scroll box (`overflow-y: auto`): a popover placed absolutely in it is cut off. Until 2026-12-22 the rows of Import's menu could not be read at 390 px for that reason.
- So in `.pg-doc-head-menu-slot` Import's menu is in the flow, a line of its own under Import, and the "…" menu grows and scrolls with it; a row too long for it wraps. The rules are beside `.pgie-importmenu` in `pg_image_editor.src.css`; the wrapper `.pgie-importwrap` is `display: contents` there, so the slot lays the menu out.
- The canvas's slot buttons are rows there, icon and words as Undo and Help (#23087). They stood as bare icons while the rule of the time they were in the bar still hid `.pgie-vlabel`.
- Another window's popover in its slot needs the same in its own stylesheet.

Tests: `tests/doc_head_test.php`; the menu in the flow: `tests/image_editor_import_test.php`. Related: docs/memory/ui/document-head-part.md, docs/memory/ui/image-editor-head.md
