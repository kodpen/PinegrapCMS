---
name: image-editor-keys
description: The Artifact Canvas's keys: shortcuts, Escape on keydown, Cancel in the file chooser, Enter and Space to focused buttons, arrows to sliders (ownsKey), focus kept after a panel redraw, panning
module: image_editor
---

## Which shortcuts and gestures work?
- Tool letters, the `?` help sheet and Tab kept inside: `image-editor-access.md`; the two-finger twist and touch targets: `image-editor-touch.md`.
- Ctrl+Alt+C and Ctrl+Alt+V copy and paste a layer's style (`image-editor-style-copy.md`).
- Ctrl/Cmd+Z undo, Ctrl/Cmd+Shift+Z or Ctrl+Y redo; + and - zoom, 0 fits, 1 is actual size. Ctrl/Cmd and the wheel (a trackpad pinch) zoom at the pointer; the wheel pans, with Shift sideways. Space and drag, the middle button, or two fingers move the view; two fingers pinch. One finger and the left button stay free for the tools.
- The full-screen button sets a full-window class and asks the browser for full screen; leaving the browser's full screen drops back to the window. Double click (two taps on touch) on the stage: actual size there from the fitted view, else fit again.

## What does Escape do, and why on keydown?
- Escape closes the help sheet, the unsaved-changes question or the save menu, else cancels the crop, else clears the layers the tool outlines, else the selected area (marching ants), else layers the tool holds unseen (`image-editor-area-deselect.md`, #7994), else leaves full screen, else closes (asking first when the document changed). The layer keys (arrows, Delete, Ctrl+D, Ctrl+C, Ctrl+A): `image-editor-layers.md`. Delete or Backspace after a click on a scene's card (its panel showing, no layer selected) deletes that scene, the last one staying (#6613).
- The eyedropper, when on, takes Escape before all of these (`image-editor-eyedropper.md`).
- It is handled on `keydown` with `preventDefault()` (PR #4324). Chromium cannot hold a second dialog `cancel` without a click between, so a `cancel`-only handler let the second Escape close the window unasked and the editor hung until a reload (#4212). The `cancel` listener stays for other close requests (a back gesture).
- It takes only a `cancel` whose target is the dialog. Cancel in the computer's file chooser sends the file input's own, which bubbles there and closed the canvas (`tests/image_editor_file_chooser_cancel_test.php`). The input stays in the canvas; `el()` hides it inline, as a site theme outranks `hidden`.
- A `close` the editor did not make (`finish()` sets `finished`) reopens the dialog with its state, the question too; where that fails it ends as unsaved, so the promise settles and `open()` works again.

## When do Enter and Space reach a button?
- On a focused button, link, chip or text field they press it (`PgImageEditorModel.ownsKey()`, tested in `tests/image_editor_model_test.php`); a checkbox keeps Space only. On the stage, a slider or the dialog Enter applies the crop and Space pans (#4213, #4294).
- Crop's Cancel brings back the unsaved flag it had on entry, so Escape after a cancelled crop closes without asking when nothing else changed.

## Who gets the arrow keys on a focused slider?
- A focused slider or radio button keeps the arrows, Home, End and the page keys (`ownsKey()` again; `tests/image_editor_keys_test.php`), so the opacity slider steps instead of nudging the selected layers; Ctrl+Z and the other shortcuts still reach the editor (#4405).

## Where does the focus go after a panel button?
- `render()` notes the focused panel control before `renderPanel()` rebuilds the panel and focuses its new copy (`PgImageEditorModel.focusMatch()`: same label and occurrence, else the same place with the same tag and classes, as a Hide that now reads Show). Only a control that is gone, hidden or disabled sends the focus to the stage (#4406).
- Closing the unsaved-changes question (Keep editing or Escape) gives the focus back to the control that had it when the question opened (`confirmReturn`), else the stage; the removed question's button left it on the page body, where the keys no longer arrive (#4701).
