---
name: image-editor-canvas-adjust
description: Adjust on an Artifact Canvas (PP3): the selected picture layer or filled frame coloured through its fields adjust and filter, stage and save from one matrix; tests
module: image_editor
---

## What does a person see?
- On a canvas (no opened photo) the Photo item's modes are Photos, 3D, Crop, Adjust and Frame (`image-editor-rail.md`).
- Adjust with one picture layer or one filled frame selected: Adjust's own panel (`image-editor-adjust.md`), the tab line Adjustments | Filters, the sliders and Details, the filter tiles showing that picture; no vignette and no sharpening, as Adjust inside. Reset in the controls' head while anything is set. A slider drag, a typed value or a tile is one undo step.
- With nothing to adjust (no layer, several, a text, a video, an svg drawing, an empty frame), one line: "Select a picture on the canvas to adjust it." A press on a layer in the mode selects it. A locked picture shows the locked line and Unlock alone (`image-editor-locked-panel.md`).

## What does the document keep?
- On the layer, as an Adjust inside layer keeps them: `adjust` (the slider values, -100 to 100, a value at 0 left out) and `filter` (a filter's name; its fixed values are added to the sliders', `colorValues()`); a duotone adds `duo` (`image-editor-duotone.md`). Reset or None leaves no field, so the layer saves as it was before. Absent is today's picture; a document saved before draws as before.
- Crop carries both onto the frame it makes (`M.cropLayer()` keeps every field).
- The server's drawing (`platform/image-server-draw.md`) does not know the fields on a picture, so a canvas with them waits for a browser.

## How is it drawn?
- One set of numbers, `M.layerColor(l)`: Adjust's `colorMatrix()` of the layer's `colorValues()`, null for none or for a layer that is no picture or filled frame.
- Stage: `coloured()` puts an SVG filter (`feColorMatrix`, `feComponentTransfer` gamma, `color-interpolation-filters="sRGB"`) on the `<image>` of the type's node alone, so an inner light or a device's body keeps its colours, as in the save (#22782: a duotone tinted the light on the canvas).
- Filter tiles: drawn from the layer's loaded picture. A picture no paint has asked for yet (a reopened canvas) is asked for once (`picture()`), and on arrival only the panel is drawn again (`renderPanel()`, not the stage), while the same layer is picked in Adjust under Filters; a failed load leaves the tiles plain and asks no more (#16617: the tiles stayed empty grey boxes on a reopened canvas).
- Save, animation, export: the image and frame types' `paint()` draw a copy of the picture coloured with `applyColor()` at its own size (at most 16 MP), kept for the next paint (eight copies); a picture that cannot be read back (another site's) paints plain.

## Where is the code?
- `assets/js/pg_image_editor_layeradjust.js` (part `layeradjust`, bundled after `layercrop`): wraps both types' `node` and `paint`, `adjustTarget()`, `filterThumbs()`, `hasColor()` and `Editor.panels.adjust`; `Editor.pointers.adjust` for the press. Labels `pg_image_editor_strings_layeradjust()`.
- Model, after the canvas crop's section: `layerAdjustable()`, `layerColor()`; `photo` and `canvas` profiles both list `adjust`. In `_adjust.js` Reset clears `adjustTarget()`'s numbers and a helper drops a picture's empty fields.

## Where is it tested?
- `tests/image_editor_canvas_adjust_test.php`: which layers take it, the numbers against Adjust's, filters, no vignette or sharpening, the bundle place, the server leaving it to a browser; on an editor the stage's filter values, the saved pixel through the same numbers, a plain picture as before, a cropped frame, the panel, Reset and None, the press; the tiles of a picture not yet loaded asking for it once and redrawing the panel only while the same layer is under Filters.

Related: docs/memory/ui/image-editor-adjust.md, docs/memory/ui/image-editor-canvas-crop.md, docs/memory/ui/image-editor-frames.md, docs/memory/ui/image-editor-rail.md
