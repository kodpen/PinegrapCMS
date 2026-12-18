---
name: image-editor-canvas-crop-keys
description: Crop on an Artifact Canvas: the stage takes the focus so Enter applies; Ctrl+Z / Ctrl+Y step through the crop's own changes and stop at its first state; no selection bar
module: image_editor
---
## How do Enter and Ctrl+Z behave inside the mode?
- When the mode takes a layer, the stage takes the focus from the button that opened it (the Crop item, a layer row), so Enter applies and the keys reach the crop (`layerCropFocus()`). Before this fix, Enter after a mouse press on Crop pressed Crop again.
- Ctrl+Z, Ctrl+Shift+Z and Ctrl+Y step through the crop's own changes, kept on `layerCrop.past` / `future` as `{ box, ratio }` (`X.layerCropSteps`): a handle or box drag, a ratio tile and Reset are one step each.
- At the crop's first state Ctrl+Z does nothing more: while the box is unapplied it never reaches the document's history (before, it undid the step before Crop and threw the box away). Apply leaves one document step; Cancel or Escape drops the crop's steps.
- An opened photo's Crop (`image-editor-crop.md`) has no such stop: its steps are document steps, and Ctrl+Z past the moment Crop was picked keeps going.
- The selection bar (Duplicate, Delete, Lock, More) is hidden in the mode, as on an opened photo's crop (`.pgie-layercrop .pgie-actwrap`); before, it stood over the crop box.

## Where is it?
- `assets/js/pg_image_editor_layercrop.js`: `layerCropFocus()`, `layerCropState()`, `layerCropStep()`, the key handler put first in `Editor.keys`; the bar's rule in `assets/css/pg_image_editor.src.css`.
- Tested in `tests/image_editor_canvas_crop_test.php` (`test_image_editor_canvas_crop_keys`).

Related: docs/memory/ui/image-editor-canvas-crop.md, docs/memory/ui/image-editor-crop.md
