---
name: image-editor-fill-grounds
description: Gradient and colour blobs on the Artifact Canvas's grounds (ML2): doc.artboard.grad, a text's bgGrad, ready gradients, M.gradBlobs(), both renderers, scenes, the server
module: image_editor
---

## What does a ground store?
- A blank canvas's background keeps its colour in `doc.artboard.background`; an optional `doc.artboard.grad` draws over it: a gradient (ML1's value: `kind` `linear` or `radial`, `angle`, `stops`) or blobs.
- Blobs: `{ kind: 'blobs', seed (whole, 1 or more), colors (three to five '#rrggbb'), soft (0-100, missing 70) }`.
- A text's background: `bg` keeps the colour and an optional `bgGrad` (a gradient, no blobs) draws over it. Choosing none deletes `bgGrad`.
- A photo's canvas fill (`doc.canvas.background`) stays a colour: the server paints it. The Canvas tool there keeps the plain colour control.

## Which pure functions draw it?
- In the model's `FILL` section, tested in `tests/image_editor_fill_test.php`: `GRAD_READY` (six fixed), `gradFromSite(colors)` (six from the site's colours, [] without; under three colours the first is mixed lighter and darker), `gradSame()`, `blobsNorm()`, `blobsShuffle(seed)` (the next seed), `gradBlobs(box, grad)`, `blobsCss()`, `groundGrad(a)`, `groundCss(a)`.
- `gradBlobs()` answers `{ base, hold, circles: [{ x, y, r, color }] }` from a seeded generator (mulberry32): the same seed gives the same picture on the stage, in a save and in every frame. `base` is the colours' mean darkened; each circle is solid to `hold` of its radius, then fades; Softness lowers `hold` and widens the circles.

## Which renderers use it?
- Stage: `paintGround(a)` (`pg_image_editor_artboard.js`) sets the frame's CSS from `M.groundCss()`: blobs as radial gradients in parts of the board, so any zoom fits. Every place that painted the frame calls it.
- Canvas: `paintGroundOn(g, a)` (`pg_image_editor_fill.js`) in `paintBase()` (saves, frames, video), `drawArtboard()` and the frame's save. `X.groundSvg(a)` draws a scene's thumbnail and the SVG file's ground.
- A text: `node()` fills its rect with `X.gradNode()` and `paint()` with `X.gradPaint()` (ML1's, from `pg_image_editor_draw.js`), in the text's box.

## How do scenes carry it?
- `grad` goes with its scene like `background`: `M.sceneList()` answers it, `sceneOpen()` puts it away and brings it back (deletes it when the scene has none), `sceneAdd()` copies it, `sceneView()` draws a scene with its own.
- A .pptx scene with a ground `grad` stays one picture (`slideBoxes()`); a text with `bgGrad` already did.
- The assistant's flat `fill` or `background` deletes the shape's `grad`, the text's `bgGrad` or the ground's `grad` (`assistApply()`).

## How is the panel put together?
- `fillPart(label, shown, set, opts)`: `opts.kinds` gives the tiles (a ground: Transparent, Color, Gradient, Color blobs; a text: No fill, Color, Gradient), `opts.solid` the colour's part shown under Color.
- Gradient chosen: the bar, the way row, "Stop color", then "Ready gradients" (`gradReady()`: two rows of six, the first from Site colours when the site has any, `X.siteColorList()`). The shape fill shows them too.
- Blobs chosen (`blobsParts()`): "Colors" with the note "3 to 5 colors": a dot per colour, add and remove dots (gone at five and at three), the core's colour control for the chosen dot; Softness (one drag one undo step) and Shuffle (a new seed).
- `groundPart()` keeps the last gradient and blobs while the editor is open.

## What does the server do?
- `pg_image_draw_plan()` leaves a board with a non-empty `grad` to a browser ('board'); `pg_image_draw_film()` does the same for a stored scene with one; a text's `bgGrad` is an unknown field ('text'). Tests: `image_draw_test.php`, `picture_server_frames_test.php`.

## Where did it come from?
- Plan `plans/canvas-modern-looks.md`, step ML2, PR #16676, drawn in `ui/image-editor-fill-drawing.md`.

Related: docs/memory/ui/image-editor-fill.md, docs/memory/ui/image-editor-scenes.md, docs/memory/platform/image-server-draw.md
