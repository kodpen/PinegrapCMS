---
name: image-editor-canvas-crop-keys
description: Crop on an Artifact Canvas: the stage takes the focus so Enter applies (also after a second Crop press); Ctrl+Z / Ctrl+Y and the Undo / Redo buttons step through the crop's own changes; no selection bar or outline, Ctrl held too
module: image_editor
---
## How do Enter and Ctrl+Z behave inside the mode?
- The stage takes the focus (`layerCropFocus()`) so Enter applies and the keys reach the crop: when the mode takes a layer (from the Crop item, a layer row), when Crop is pressed again in the mode bar while the mode already holds the layer (`modeAgain()`, called by `modeSwitch()` for the open mode), and when a press starts a drag on the box. Before, Enter after a mouse press on Crop pressed Crop again; after a second Crop press (Photo had reopened the mode) it still did (#16573).
- Ctrl+Z, Ctrl+Shift+Z and Ctrl+Y step through the crop's own changes, kept on `layerCrop.past` / `future` as `{ box, ratio }` (`X.layerCropSteps`): a handle or box drag, a ratio tile and Reset are one step each.
- The top bar's Undo and Redo buttons do the same inside the mode (`undo()` / `redo()` wrapped). Before, a press undid the document's step before Crop (a photo just placed went away) and the box was thrown away.
- At the crop's first state Ctrl+Z does nothing more: while the box is unapplied it never reaches the document's history (before, it undid the step before Crop and threw the box away). Apply leaves one document step; Cancel or Escape drops the crop's steps.
- An opened photo's Crop (`image-editor-crop.md`) has no such stop: its steps are document steps, and Ctrl+Z past the moment Crop was picked keeps going.
- The selection bar (Duplicate, Delete, Lock, More) and the layer's outline and handles are not drawn in the mode, as on an opened photo's crop: `renderActions()` gives the bar no commands and `renderSelection()` draws nothing while `layerCropping()`. The CSS rule `.pgie-layercrop .pgie-actwrap` alone lost to `.pgie-actwrap.pgie-actobj.on`: Ctrl held for Ctrl+Z draws the selection in the crop tool (`selectShown()`), so the bar and the handles came back over the box (#16574).

## Where is it?
- `assets/js/pg_image_editor_layercrop.js`: `layerCropFocus()`, `modeAgain()`, `layerCropState()`, `layerCropStep()`, the key handler put first in `Editor.keys`; the bar's guard in `renderActions()` (`pg_image_editor_actions.js`), the outline's in `renderSelection()` (`pg_image_editor_layers.js`), the CSS rule in `assets/css/pg_image_editor.src.css`.
- Tested in `tests/image_editor_canvas_crop_test.php` (`test_image_editor_canvas_crop_keys`, `test_image_editor_canvas_crop_refocus_and_bar`).

Related: docs/memory/ui/image-editor-canvas-crop.md, docs/memory/ui/image-editor-crop.md
