---
name: image-editor-fill-see-through
description: The Artifact Canvas's gradients with a see-through stop (alpha) and a radial gradient's centre (cx, cy): what is stored, what lies under a ground, the Fill part's Opacity row, centre fields and point
module: image_editor
---

## What does a gradient store beside its colours?
- A stop takes an optional `alpha` 0 to 1; a radial gradient an optional centre `cx`, `cy`, 0 to 1 of the box's width and height. Without them a stop is opaque and the centre the middle, and the document draws exactly as before.
- `M.gradNorm()` writes `alpha` only under 1 and `cx`, `cy` only on a radial gradient off the middle, so an older value comes out unchanged. Turned to Linear in the panel, a gradient loses its centre.
- The same value serves a shape's fill, a text's letters, a text's background and a blank canvas's ground. Colour blobs take neither.
- An assistant or an agent gives them in `gradient`, refused outside 0 to 1 and a centre refused on a linear one (`workspace/canvas-look-fields.md`).

## What is seen through a stop?
- Behind a shape or a text: the layers under it. Behind a blank canvas's ground: the canvas's own colour (`doc.artboard.background`), and nothing where that is Transparent (the stage shows its checker, the PNG stays see-through). A look recolours that colour too (`image-editor-looks-canvas-colour.md`).

## Why has the stage's CSS more stops than the document?
- CSS mixes two stops with the opacity counted into the colour; SVG and a canvas mix colour and opacity apart. Shapes and saves are SVG and canvas, so that way is the truth: where colour and opacity both change between two stops, `M.gradCss()` puts 15 stops between them that follow it. A ground would else look different on the stage from its saved picture.
- A colour that shall only fade out keeps its colour in the see-through stop (`#fde047` to `#fde047` at 0), not white or black at 0.

## How is it set in the panel?
- "Stop color" has the slider row "Opacity" for the chosen stop; the bar and the Gradient tile show the checker through it. A stop added on the bar takes the opacity found there; a moved or reversed one keeps its own.
- Radial: number fields X and Y (per cent of the box) stand where Linear has the Angle, on a shape, a text and a ground alike.
- A selected shape with a radial fill has a point at the centre (`data-h="gradc"`): dragged it moves the centre, inside the box, holding to the middle of a side within 5 px; one drag is one undo step. It turns and mirrors with the shape (`M.gradPoint()`, `M.gradPointDrag()`). On a shape under 48 px on the screen it is left out, or it would take every press that moves the shape. A text and a ground have the fields alone.

## Who draws it?
- The editor, on the stage and in every save (`gradNode()` with `stop-opacity`, `gradPaint()` with `rgba()`). An exported SVG keeps `stop-opacity` and the centre, and an import draws them again.
- The server's own drawing knows no gradient fill, see-through or not: such a canvas waits for a browser (`platform/image-server-draw.md`).
- Measured (2026-12-23): both scenes of the plan and a document of opaque gradients drawn by the old and the new editor: no pixel differs.

## Tests?
- `tests/image_editor_fill_test.php` (`…_see_through_…`, `…_centre_point`), `tests/canvas_look_fields_test.php`. Added in PR #18796.

Related: docs/memory/ui/image-editor-fill.md, docs/memory/ui/image-editor-fill-grounds.md, docs/memory/workspace/canvas-look-fields.md
