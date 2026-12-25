---
name: canvas-drawing-quality-steps
description: CQ1-CQ4 of plans/canvas-drawing-quality.md: an svg layer painted whole, a save that names lost layers, words apart for agents, an agent's save into Files that keeps its words
---

## What does CQ1 change?
- Today an svg layer is painted as a picture as large as its geometry box (`svgPictureSrc()`, `pg_image_editor_svg.js`), and the server clips to the same box (`pg_image_draw_svg_document()`). A blur, a shadow, half of a stroke, a round line end and a wide letter fall outside and are cut; the stage clips nothing.
- The picture's frame grows by all that the element can paint (stroke, line ends, markers, the filter's reach, a letter's overhang), in the layer's own space, so that a moving layer's picture is still loaded once and not for every frame.
- The other way round, an SVG imported as one layer is clipped at its own frame by a save, as a browser draws an SVG file, but runs over it on the stage: the stage clips it too.
- A top element's `mix-blend-mode` becomes the layer's `blend` where the canvas has that mode: a painted picture does not know what lies under it.
- Handles, hits and alignment keep the geometry box. Tests: the frame for a stroke, a blur, a round end and a turned layer, the same numbers in both painters.
- Measure: the scene split, 7.8 % of the pixels off today, under 0.5 % after.

## What does CQ2 change?
- `pg_image_editor_save_canvas()` does not read the answer of `pg_image_editor_canvas_keep()`: a document over 1 MB, or with a picture inside an SVG, is not kept, the file gets flat pixels, its words leave the translation, and the editor says it was saved.
- The answer gains `kept` and `why` (too large, a picture inside an SVG, no versions kept here). The editor then stays open with its notice: "The picture is saved, but its layers are not: …", and what helps. The agents' routes give the same reason.
- Screen check: a save of a canvas with an SVG that holds a picture, and of one over the limit, at 1440 and 390 px.

## What does CQ3 change?
- `layers` takes a third word, `words`: on the create route, on an edit's `add` and `svg`, and in the assistants' `draw_canvas` (`ws_canvas_from_svg()`, `canvas_split*.php`). `one` and `split` stay as they are.
- The art stays one svg layer. It is cut in two only where something drawn after a text covers that text; a text nothing covers lies above all.
- A text at any depth is taken: place and look come from its groups' transforms and attributes and from style rules of a single class, element or id. A gradient over the whole text becomes the layer's `gradient`, a stroke its `outline`.
- It stays in the drawing under a filter, mask, clip or blend, on a path, on a slanted face, in a font that is not offered, or when a part of its line has a colour of its own.
- The answer counts the texts taken (`texts`) and names those left with the reason (`texts_left`), so that an agent can write them again.
- An `image` that names a file of the site becomes a picture layer at any depth, by the same cut.
- Measure: 10 of the scene's 13 texts are text layers (0 today); the title in two colours and the two slanted ones are named; the art's pixels do not change.

## What does CQ4 change?
- `ws_canvas_save_write()` writes a flat copy of a picture; only a .pptx keeps its document. A PNG keeps the canvas's document and words, as a person's "Save to Files as a picture" does (`ui/image-editor-send.md`). Another format stays a flat copy.
- The answer says `layers_kept`, and the route's text says that a translated page needs the PNG.
- A saved canvas so enters the site's translation; a canvas in a channel still does not (`core/picture-text-overview.md`).

Related: docs/memory/plans/canvas-drawing-quality.md, docs/memory/workspace/agent-canvas-layers.md, docs/memory/workspace/agent-canvas-save.md
