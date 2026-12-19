---
name: canvas-modern-looks-steps
description: Steps ML1-ML7 of plans/canvas-modern-looks.md, the surface: gradient on shapes and grounds, blend modes and their save over a photo, texture, shadow on shapes and pictures, duotone
---

## Which steps are there? (claim as `[plan:canvas-modern-looks] ML1 — …`)
S under 400 product lines, M about 1,000. A step's memory file is `ui/image-editor-<its part>.md`. ML1 and ML2 are drawn: `ui/image-editor-fill-drawing.md`.

- ML1 (M) `free` after CP1 to CP5 of `canvas-panel-redraw`: gradient on shapes. A value `grad`: `kind` (`linear`, `radial`), `angle` (degrees), `stops` (two to five of `at` 0-1 and `color`). A drawn layer takes `fill: 'gradient'` with `grad`; its stroke keeps `color`.
  - Pure: `M.gradLine(box, grad)` (linear as CSS draws it: the line through the box's centre, long enough that the corners fall on its ends; radial from the centre to the farthest corner; in the box's frame, so it turns with the layer), `M.gradStops()` (sorted, cut to range), `M.gradCss()`. Tests `tests/image_editor_fill_test.php`.
  - A new part file `pg_image_editor_fill.js`: the Fill part and the gradient bar, used by Draw's and Select's "Shape fill".
- ML2 (M): gradient on grounds. The Fill part on a blank canvas's background (`doc.artboard.background`) and a text's background (`bg`): a colour as today, or a `grad`. Ready gradients: six from Site colours (pure `M.gradFromSite()`), six fixed.
  - Blobs: `kind: 'blobs'` with `seed`, three to five colours and `soft`; pure `M.gradBlobs(box, grad)` answers circles (centre, radius, colour) from a seeded generator, drawn as radial gradients one over the other by both renderers.
  - A photo's canvas fill (`doc.canvas.background`) stays a colour: the server paints it.
- ML3 (M): blend modes on a blank canvas. A layer's `blend` (`multiply`, `screen`, `overlay`, `soft-light`; absent is normal). Stage: `mix-blend-mode` on the layer's node, the layers' group isolated; canvas: `globalCompositeOperation` in `paintLayers()` and `paintMoving()`. A group blends as one. Select's panel shows the Blend row on a blank canvas only.
- ML4 (M): blend over a photo. The server lays the overlay on with plain alpha, so the browser premixes: `plans/canvas-modern-looks-premix.md`. The Blend row then shows on a photo too.
- ML5 (M): texture. A layer's `texture`: `kind` (`grain`, `paper`, `dots`), `amount` (0-100), `size` (1-4), `seed`; `doc.artboard.texture` the same for the ground. Pure `M.textureTile(kind, size, seed)` answers a 256 px grey tile's bytes (same seed, same bytes); both renderers lay it as a pattern cut to the layer's own shape, soft light at the amount. Over a photo it goes through ML4's premix. Part file `pg_image_editor_texture.js`.
- ML6 (S): shadow on shapes, pictures, stickers and photo frames. Drawn layers already draw `shadow` (`blur`, `dx`, `dy`, `color`) and no panel sets it. The Text panel's shadow control becomes the core's Shadow part; Draw, Sticker, Elements and photo frames show it, and the layer types that lack the drawing gain it as drawn layers have it.
- ML7 (S): duotone. Adjust's Filters gain a filter of two colours: out = dark + luma x (light - dark), one more matrix through `colorMatrix()` and `pg_image_edit_color()`, held by the shared test. Document: `filter: 'duotone'` with `duo: [dark, light]`. Six ready pairs (the first two from Site colours) and Custom. The save path on the server is shared: no other step edits it meanwhile.
  - A canvas's picture layer and filled frame take it too, through the Adjust they have (`ui/image-editor-canvas-adjust.md`): the layer keeps `filter: 'duotone'` and `duo`, `M.layerColor()` gives the same matrix to the stage's filter and to `paint()`, and `tests/image_editor_canvas_adjust_test.php` holds a duotone layer's stage values and saved pixel.

Related: docs/memory/plans/canvas-modern-looks.md, docs/memory/plans/canvas-modern-looks-premix.md, docs/memory/ui/image-editor-draw.md, docs/memory/ui/image-editor-adjust.md
