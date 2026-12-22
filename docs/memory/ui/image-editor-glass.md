---
name: image-editor-glass
description: Artifact Canvas glass (ML17): the Fill part's Glass tile on a Box or ellipse, fill 'glass' and l.glass (Blurriness, Glass tint, Edge light), stage <use> blur, canvas blur, premix
module: image_editor
---

## What does glass store?
- A drawn `rect` or `ellipse` with `fill: 'glass'` and `glass`: `blur` 0-40 (thousandths of the board's shorter side, the save box's), `tint` `{ color, amount 0-60 % }`, `edge` (true lights the inside edge). `M.glassNorm()` cuts each to its range; a missing blur or tint is the default's, a missing edge is off. A glass fill with no value draws `GLASS_DEFAULT` (blur 12, white at 20 %, edge on).
- `glass` is kept only under a glass fill: another fill deletes it (Draw's setter, `newShape()`). Another kind given the tool's glass fill, or picked with a box when Glass is chosen, draws Tint (`soft`). Undo, copy and Duplicate carry it.

## How is it drawn?
- What lies under the layer shows again inside its shape, blurred; over it the tint (the path's fill, `M.glassTint()`), then the stroke, then the edge light: the outline at twice `M.glassEdgeWidth()` (1.2 % of the shorter side, at least 1) in `GLASS_EDGE`, clipped to the shape. Tint and edge are the draw part's (`drawnNode()`, `drawnPaint()`).
- Stage (`pg_image_editor_glass.js`, wrapping `renderLayers()` and its `Editor.views` entry): first in the layer's `<g>`, a `<use>` of a group in `defs` holding the backdrop (a blank canvas's ground by `X.groundSvg()`, or the photo as an `<image>` at `M.placedMatrix()` with its colour filter) and a `<use>` of every node drawn before it; through `feGaussianBlur` (stdDeviation `M.glassBlurPx()`), under an alpha mask of the layer's `M.glassCut()` node, at its opacity.
- Canvas (`paintLayers()` calls `glassPaint()` before the layer): the canvas drawn so far, cut to the layer's box plus three blurs, through `filter: blur()`; where a canvas has no `filter`, `M.glassBlurPixels()` (premultiplied, `M.boxBlur()` three times at `M.boxBlurRadius()`). Kept where the cut shape (eraser and turn included) has pixels. A moving layer blurs the whole canvas.
- In a blended group the canvas sees only that group's canvas; the stage sees all below.

## Where is it offered?
- `glassHere()` = `textureHere()`: a blank canvas, and a photo whose save premixes; never on an opened SVG file. Elsewhere a glass layer draws only its tint and edge.
- The Fill part (`fillPart()` wrapped) of a Box or an ellipse gains the fifth tile, Glass (`.pgie-kinds5`, five columns). Chosen, three rows follow: Blurriness (0-40), Glass tint (the colour control) with Strength (0-60 %), and Edge light as an on-off button. A drag is one undo step.

## How is it saved?
- Blank canvas: `drawArtboard()` paints it through the same `paintLayers()`.
- Photo: `M.premixNeeded()` is true for a visible glass layer (`M.glassAny()`), so the save fetches the base (`image-editor-blend-photo.md`). In the plain overlay (`N`) glass paints its cut shape opaque, so the premixed overlay holds the blurred pixels.
- The server's drawing leaves a document with a glass fill or a `glass` value to a browser (`tests/image_draw_test.php`); a slide keeps a scene with glass as one picture (`slideBox()`).

## How is it checked?
- `tests/image_editor_glass_test.php`: `glassNorm()`, `glassOf()`, lengths, tint, cut, `premixNeeded()`, a press inside hits it, `boxBlur()` (means, clear edge, light kept), `boxBlurRadius()`, `glassBlurPixels()`.
- Sandbox (2026-12-19), 1200 x 800 blank canvas, a glass box (blur 20) over three shapes and a glass ellipse turned 20°: stage at 100 % and the saved PNG within 2 levels at twelve points; the PNG without canvas `filter` (box blurs) within 3. A 350 px photo with a glass box: the premixed overlay laid on the base equals the painted picture within 1 level at every pixel. Panel at 1440 (light, dark) and 390.

## Where did it come from?
- Plan `image-editor-modern-looks.md`, step ML17.

Related: docs/memory/ui/image-editor-fill.md, docs/memory/ui/image-editor-blend-photo.md, docs/memory/ui/image-editor-modern-looks.md
