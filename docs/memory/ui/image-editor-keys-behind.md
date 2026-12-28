---
name: image-editor-keys-behind
description: The Artifact Canvas open over a screen: its keys never reach the listing or the design behind it, where the focus goes when Undo or Redo switches off, which fields keep Ctrl+Z
module: image_editor
---

## Who takes a key while the Artifact Canvas is open over a screen?
- The canvas, or nobody (#22648). Its `<dialog>` stops every `keydown` but Escape and Tab from bubbling to the screen's handlers.
- A key pressed while nothing holds the focus goes to the page body, past the dialog. `strayKey()` (on the window, on the way down) gives the focus and the key to the box in front, else the stage. A window opened over the canvas keeps its keys; one open before it does not.
- Symptom it mended: after an Undo to the first step, Delete binned the edited picture in the File Manager and Ctrl+Z undid there (#22642); in the visual designer Delete removed the selected element.

## What does a screen's own key handler ask before it acts?
- `document.querySelector('dialog[open], .drawer[open]')`, never `.dialog[open]`: the canvas is `<dialog class="pgie-dialog">`, without Bootstrap's class, and so are a few other windows.
- A handler that listens on the way down (capture) is reached before the canvas can stop the key, so it must ask itself, as the designer's Help key does (`_sdHelpKey()`).

## Where does the focus go when Undo or Redo switches itself off?
- To the stage. In Chromium a button disabled under the focus still reads as `document.activeElement` during the redraw and drops to the page body a moment later, so `focusBack()` counts a disabled element as lost.

## Which fields keep Ctrl+Z for themselves?
- Those letters are typed into (`PgImageEditorModel.typesIn()`): text-like inputs, a textarea, an editable box. A colour, slider, checkbox, radio, file or button field has no undo, so Ctrl+Z, Ctrl+Y and the pasting of a copied layer reach the canvas (#22643). A list keeps its letters and arrows, but not Ctrl+Z and Ctrl+Y.

Tests: `tests/image_editor_keys_behind_test.php`.
