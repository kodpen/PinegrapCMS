---
name: image-editor-looks-in-motion
description: Artifact Canvas: shadow, texture and opacity of a layer that moves, is drawn on, typed or see-through, the same on the stage and in a frame, GIF or video; who draws what
module: image_editor
---

## Who puts what on a moving layer in a frame?
- `movingAt(l, time)` (`pg_image_editor_render.js`) answers its state, its matrix `m` and its wipe's box. `paintMoving()` draws the shape in its place and nothing else.
- `paintLayers()` (`pg_image_editor_layers.js`) adds the rest round the finished look, as the stage's `<g>` does: the opacity over layer, shadow and texture together (`blendPaint()`'s `alpha`), the wipe's clip over all three, a shadow that grows with the layer.
- Before #22782 the opacity and the wipe were inside: a fading picture's shadow came in full at once or not at all, a wipe did not cut the shadow, a layer that grew in kept its full shadow.

## Which way does a turning layer's shadow fall?
- The same way at every moment, as at rest at any angle. The stage's motion turns the whole `<g>`, so `motionShadows()` turns each `feDropShadow` back (`shadowsTurned()` in `pg_image_editor_shadow.js`, `shadowTurned()` in the model), a word's or a letter's by its own turn too.
- An inner light's canvas (`lightPaint()`) and the picture of a stroke being drawn on (`drawCut()`) do the same.

## What does a texture do?
- It goes with its layer: `paintTexture()` takes the matrix `m`; at rest its origin is the board's. Its area is the board and as much again on every side, for a layer that comes in from outside.
- While letters are typed, a line is drawn on or words come one by one, `textureAgain()` cuts it anew to what is drawn at that moment; before, the stage lost it until the animation ended.

## What about a stroke drawn on?
- Its picture (`drawCut()`) holds the layer's opacity; the shadow of a type that has none of its own is put on by `paintLayers()`. Before, both came twice.
- Glass is the exception: its picture is opaque, as the backdrop takes the opacity too.

## How is a see-through layer of several parts painted?
- A fill with its line, an arrow, a sticker, a device: opaque together, laid on once (`partsOf()`), as an SVG group's opacity is. Before, the fill showed through the line in the saved file.
- Not for a picture (one part), a text, or a drawn layer with a shadow: those see to it themselves.

## How is it checked?
- `tests/image_editor_surface_looks_hunt_test.php`. In Chromium the stage against `renderFrame()`: the looks and the limits in `image-editor-surface-looks-hunt.md`.

Related: docs/memory/ui/image-editor-render.md, docs/memory/ui/image-editor-shadow.md, docs/memory/ui/image-editor-texture.md, docs/memory/ui/image-editor-glass-blend-motion.md
