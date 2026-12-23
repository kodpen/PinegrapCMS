---
name: image-editor-svg-picture-frame
description: How large the picture of an svg layer is in a save, in the editor and on the server: the box grown by strokes, line ends, markers, filters and letters; an imported SVG clipped to its own frame
module: image_editor, image_draw
---

## How large is an svg layer's picture?
- The layer's box (`vb`) is its geometry: a blur, a shadow, half of a stroke, a round line end and a wide letter lie outside it. A save's picture is that box grown by all the element can paint, in the layer's own space.
- Handles, hits and alignment keep the geometry box.

## What about an SVG imported as one layer?
- It is a file with a frame of its own: a save and the stage both clip it there, as a browser draws an SVG file.

Related: docs/memory/ui/image-editor-import.md, docs/memory/platform/image-server-draw.md
