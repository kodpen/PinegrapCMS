---
name: image-editor-fill
description: The Artifact Canvas's Fill part and gradient on shapes (ML1): the grad value, the model's FILL section, both renderers, the gradient bar, the server and a slide
module: image_editor
---

## What does a gradient on a shape store?
- A drawn closed layer takes `fill: 'gradient'` with `grad`: `kind` (`linear`, `radial`), `angle` (degrees as CSS: 0 runs up, 90 to the right; missing is 180), `stops` (two to five of `at` 0-1 and `color` `#rrggbb`). The stroke keeps `color`.
- Both are optional: without them a layer draws as before. `grad` is kept only under a gradient fill: another fill deletes it, and a new shape gets it only when the tool's fill is Gradient (so a plain box stays one the server can draw).
- A fill of `gradient` whose stops are unusable (fewer than two hex colours) draws no fill.

## Which pure functions draw it?
- The model's `FILL` section (`pg_image_editor_model.js`), tested in `tests/image_editor_fill_test.php`: `gradStops()` (sorted, cut to 0-1 and five, bad colours out, null under two), `gradNorm()`.
- `gradLine(box, grad)` (linear: the line through the box's centre, long enough that the far corners fall on its ends; radial: centre to the farthest corner; in the box's own frame), `gradCss(grad, flat)`, `gradBarAt()`, `gradColorAt()`, `gradAdd()`, `gradReverse()`, `gradFill(l)` (the layer's gradient or null), `GRAD_DEFAULT`.
- `pg_image_editor_draw.js`: `node()` puts a `linearGradient`/`radialGradient` (user space, box frame) in the layer's group and fills the path with it; `paint()` fills with `createLinearGradient`/`createRadialGradient` from the same `gradLine()`. Both sit inside the box's turn and mirror, so the gradient turns and mirrors with the shape; frames and video come through the same `paint()`.
- `hitShape()` hits the inside of a gradient-filled shape as of a solid one.

## How is the Fill part built?
- `pg_image_editor_fill.js`, `Editor.prototype.fillPart(label, shown, set)`, used by Draw's panel and Select's (the drawn layers' `panel`): `div.pgie-part.pgie-fill` with the head "Shape fill" and the chosen kind's name, four tiles (`pgie-ratios pgie-kinds4`, 68 px) No fill, Color, Tint, Gradient, each drawing its own fill in the layer's colour (Gradient in the current gradient).
- Gradient chosen: the gradient bar (`div.pgie-gbar` with `div.pgie-gbar-track` and a `button.pgie-gstop[role=slider]` per stop), the way row (`div.pgie-gway`: Linear and Radial icon row, the Angle number field 0-359, hidden for Radial, Reverse), then a part "Stop color" (the core's colour control for the chosen stop) and "Ready gradients". The same part serves a ground and a text's background with other tiles: `image-editor-fill-grounds.md`.
- The drawing is `ui/image-editor-fill-drawing.md`; the rules sit under "Fill" in `pg_image_editor.src.css`.

## How does the gradient bar behave?
- Painted left to right whatever the angle; the stops lie 14 px in from each end. A press on the bar adds a stop in the colour painted there, chosen (five at most; a ghost knob shows where on hover, none at five). A drag moves a stop; dragged more than 24 px above or below the bar it fades and goes when let go (two always stay). One drag is one undo step.
- Each knob is a slider for the keys: arrows 1 %, Shift 10 %, Home and End, Delete or Backspace removes; Tab walks the knobs and the focused one is the chosen stop. The knob keeps the focus while the panel is drawn again (`fillFocus`).
- The Angle field steps 1°, 10° with Shift, as every number field.

## What do the server and a slide do with it?
- The server's drawing (`platform/image-server-draw.md`) leaves a document with a shape fill other than none, solid or soft, or with a `grad`, to a browser (`tests/image_draw_test.php`).
- A .pptx scene with a gradient-filled shape stays one picture (`slideBox()` in the model answers null).

## Where did it come from?
- Plan `plans/canvas-modern-looks.md`, step ML1, PR #16622.

Related: docs/memory/ui/image-editor-fill-drawing.md, docs/memory/ui/image-editor-draw.md, docs/memory/platform/image-server-draw.md
