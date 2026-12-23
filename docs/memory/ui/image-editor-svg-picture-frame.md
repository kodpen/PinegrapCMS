---
name: image-editor-svg-picture-frame
description: How large the picture of an svg layer is in a save, in the editor and on the server: the box grown by strokes, line ends, markers, filters and letters; an imported SVG clipped to its own frame
module: image_editor, image_draw, image_draw_svg
---

## How large is an svg layer's picture?
- The layer's box (`vb`) is its geometry: a blur, a shadow, half of a stroke, a round line end and a wide letter lie outside it. A save's picture is that box grown by all the element can paint (`M.svgFrame()`), in the layer's own space. Before #18793 it was the bare box, and shadows, strokes and round ends were cut off in the saved picture while the stage showed them.
- Both sides grow alike (left as right, top as bottom), so the centre, and with it the layer's turn and mirror, stays where it was.
- Handles, hits and alignment keep the geometry box.

## How is the growth worked out?
- `M.svgReach(markup, defs, rootId, vb, per)` walks the markup from the leaves up, through each element's transform: stroke width with its caps and miter joins, markers, filter regions, letters, `use`, and the document's style rules. It reads text only, so it needs no page and gives the same numbers in a test.
- It may answer too much (a bigger transparent margin), never too little.
- `includes/fn/image_draw_svg.php` is the server's twin (`pg_image_draw_svg_reach()`, `pg_image_draw_svg_frame()`), called for a still picture and for the tile of an animation's layer. Change both; `tests/image_editor_svg_test.php` holds them to one list of cases.

## What about an SVG imported as one layer?
- It is a file with a frame of its own: a save, the stage and the saved SVG all clip it there, as a browser draws an SVG file. The saved SVG carries the clip as `<layer id>-frame`.
- Break apart drops the clip: each part is whole.

## What happens to a blend mode inside an SVG?
- `mix-blend-mode` of a top-level element becomes the layer's own blend when it is one of `M.BLEND_MODES`, as its picture alone cannot mix with what lies under it.
- One deeper in the drawing mixes within the drawing only, on the stage too.

## How close is it?
- Pixels more than 8 of 255 off the browser's own drawing, `scene.svg` split: 7.8 % before, 0.2 % (Import and Break apart) and 0.5 % (an agent's split) after.
- `scene-plain.svg`, its shapes drawn by librsvg: 0.8 % before, 0.4 % after.

Related: docs/memory/ui/image-editor-import.md, docs/memory/platform/image-server-draw.md
