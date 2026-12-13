---
name: designer-dialog-opener
description: A Modal or Offcanvas from the Components tab comes with the button that opens it (_sdPlaceDialogOpener); copy, paste and delete of the pair; issue #15350
---

## What does a Components-tab Modal or Offcanvas add?
- The dialog and, right before it in the same parent, a `button.btn.btn-primary` (`type="button"`) with `data-bs-toggle` (`modal` / `offcanvas`) and `data-bs-target="#<dialog id>"`; the offcanvas opener also has `aria-controls`.
- Its text is "Open modal" / "Open menu" (the offcanvas title is "Menu"); its Layers name "Modal opener" / "Offcanvas opener". All through `_sdT()`.
- Before (issue #15350), the palette added the dialog alone: on the published page nothing opened it unless the operator added a button and typed the two attributes in Attributes. On the canvas the bar's Show hid the gap.
- Architect (2026-12-13): a Modal or Offcanvas from the Components tab comes with its opener, a button right before the dialog; the pair copied together is renewed together, a button copied alone opens the same dialog, deleting the button leaves the dialog; existing pages are not touched.

## How is the opener put in?
- `createFromPalette()` still returns one node (the dialog); the opener waits in `_sdPendingOpeners` (WeakMap) until an insert path has put the dialog in a tree, then `_sdPlaceDialogOpener(dialog)` splices it in before the dialog, once.
- Called by every Components-tab insert: `handleDrop()` (palette source), the drop into a widget's tree, `_paletteInsert()`, the palette row click, and the document host's `place()`.
- A new insert path for palette items calls it too, or a modal comes without its opener.

## What do copy, paste and delete do?
- Duplicate or Paste of a parent holding both: `_sdCopyFreshIds()` renews the dialog id and the button's target together.
- Paste of several nodes gives them fresh ids as one set (`_sdCopyFreshIds({ children: copies }, …)` in `_sdPasteNodes()`), so the button and dialog copied side by side stay paired. Before, each node was renewed alone and the pasted button opened the original dialog.
- A button copied alone keeps its target and opens the same dialog; Duplicate of the dialog alone gives it a new id with no opener.
- Deleting the button leaves the dialog; existing pages get no opener.

## What comes later?
- An "Opens" row in a button's Options to pick the dialog it opens: a separate later change (issue #15350 part b).

## What tests cover it?
- `tests/designer_interactive_blocks_test.php`: `test_designer_palette_dialog_comes_with_its_opener`, `..._opener_wiring`, `test_designer_paste_dialog_with_its_opener`.
