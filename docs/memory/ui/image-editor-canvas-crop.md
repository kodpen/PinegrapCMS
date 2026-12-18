---
name: image-editor-canvas-crop
description: Crop on an Artifact Canvas (PP2): the Photo item's Crop mode cuts the one selected picture layer; Apply makes it a rectangle photo frame; the line when nothing is cropped; the zoom limit; tests
module: image_editor
---

## What does a person see?
- On a canvas (no opened photo) the Photo item's modes are Photos, Crop and Frame; Photos opens first (`image-editor-rail.md`).
- Crop with one picture layer selected: the whole photo shows faint round the crop box, the box's eight handles cut and its inside moves it, the photo stays still; the box turns with a turned picture. The panel: the mode bar, the Ratio tiles (the chosen ratio in the part head), the foot bar Reset, Cancel, Apply.
- Apply (or Enter, or another tool, Save, Send) is one undo step and leaves Select with the layer selected; Cancel or Escape leaves the layer as it was. Nothing in the document changes before Apply.
- A press on another layer applies this crop and takes that one.
- With nothing to crop, one line: "Select a picture on the canvas to crop it."; a video, an SVG drawing (`svg` layer) and an Unsplash photo (kept by its address) each have their own line saying they are not cropped (`M.cropRefusal()`).
- Rotate, Straighten, Crop shape and Output size stay an opened photo's.

## What does Apply keep?
- The cut is kept as fields, never in the pixels: `M.cropLayer()` makes the picture layer a frame `{ type: 'frame', shape: 'rect', d: 'M0 0 H100 V100 H0 Z', vw: 100, vh: 100 }` holding the same picture (`image-editor-frames.md`: `src`, `pw`, `ph`, `zoom`, `fx`, `fy`), its box the crop box, so the stage, a save, an animation and every export draw it with the frame's drawers.
- The photo stays on the same points of the board, turned or not. `pw`, `ph` are the picture's own size when it is drawn at its shape, else the drawn size (a stretched picture stays stretched).
- Every other field is carried: id, `credit`, `alt`, `fileId`, `fileName`, the turn, the opacity, the name, `anim`. The frame's panel shows an Openverse credit line as a picture's does.
- Crop on such a frame (a filled `rect` frame) opens the mode with the whole photo and its box; Reset then Apply makes it a picture layer again, without the frame's fields.

## How small can the box be?
- The frame zooms its photo at most `FRAME_ZOOM`'s top, so the box stops at an eighth of the photo on the axis that zooms least (`M.cropHeld()`). PP2 raised the top from 4 to 8; a frame's Zoom slider runs 100-800 %.

## Where is the code?
- `assets/js/pg_image_editor_layercrop.js` (part `layercrop`, bundled after `openverse`): `this.layerCrop` `{ id, was, photo, box }` from `M.cropPhoto()`, kept in step with the selection, the tool and an undo by `layerCropSync()`; `applyLayerCrop()`, `cancelLayerCrop()`, `resetLayerCrop()`, `layerCropRatio()`; the panel `layerCropPanel()` in `Editor.panels.crop` when the document has no `source`.
- The box is the opened photo's `.pgie-cropbox`, placed by `M.cropPlace()`, turned, undimmed (`.pgie-layercrop`); its drags go to the `…LayerCropDrag` handlers in the photo's units (`M.cropPoint()`).
- The stage draws the cut layer through a wrapped `layerNode()` only inside the stage's drawing (`frameStage`); a save meanwhile holds the layer as it is.
- `cropping()` stays an opened photo's (its geometry drawing reads `doc.source`); the canvas mode wraps `pickTool`, `save`, `sendTo`, Enter and Escape instead.
- Model, in the photo frames section: `cropRefusal()`, `cropPhoto()`, `cropPoint()`, `cropPlace()`, `cropHeld()`, `cropLayer()`. Labels `pg_image_editor_strings_layercrop()`.

## Where is it tested?
- `tests/image_editor_canvas_crop_test.php`: the refusals, the numbers, a turned picture, the zoom limit, the bundle place; on an editor the stage's faint photo, Escape, Apply in one step, the frame's stage drawing and save painting at the numbers the crop showed, a plain picture drawn as before.

Related: docs/memory/ui/image-editor-frames.md, docs/memory/ui/image-editor-crop.md, docs/memory/ui/image-editor-rail.md, docs/memory/ui/image-editor-photos-mode.md
