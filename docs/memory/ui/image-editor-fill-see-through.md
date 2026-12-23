---
name: image-editor-fill-see-through
description: The Artifact Canvas's gradients with a see-through stop (alpha) and a radial gradient's centre (cx, cy): what is stored, what lies under a ground, the Fill part's Opacity row, centre fields and point
module: image_editor
---

## What does a gradient store beside its colours?
- A stop takes an optional `alpha` 0 to 1; a radial gradient an optional centre `cx`, `cy`, 0 to 1 of the box's width and height. Without them a stop is opaque and the centre the middle, and the document draws exactly as before.
- `M.gradNorm()` writes `alpha` only under 1 and `cx`, `cy` only on a radial gradient off the middle, so an older document's value comes out unchanged.
- The same value serves a shape's fill, a text's letters, a text's background and a blank canvas's ground. Colour blobs take neither.

## What is seen through a stop?
- Behind a shape or a text: the layers under it. Behind a blank canvas's ground: the canvas's own colour (`doc.artboard.background`), and nothing where that is Transparent.
- Colours between two stops are mixed as the browser's CSS gradient mixes them, with the alpha in the colour, so a fade to nothing does not turn grey on the way.

Related: docs/memory/ui/image-editor-fill.md, docs/memory/ui/image-editor-fill-grounds.md, docs/memory/workspace/canvas-look-fields.md
