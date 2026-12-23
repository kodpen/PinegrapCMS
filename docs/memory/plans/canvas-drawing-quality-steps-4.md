---
name: canvas-drawing-quality-steps-4
description: CQ12-CQ14b of plans/canvas-drawing-quality.md: see-through gradient stops and a radial centre, Soft edge and Inner light, words the server draws by itself; what the plan leaves out and what is open
---

## What does CQ12 change?
- A stop takes `alpha` 0 to 1, a radial gradient a centre `cx`, `cy` 0 to 1 (the middle without them): a highlight off the middle, a glow that fades into the ground. Both are refused today (`ws_canvas_look_value()`).
- Fill part (`ui/image-editor-fill.md`): "Stop color" gains a slider row "Opacity"; for Radial two number fields for the centre stand where Linear has the Angle, and a point on the shape is dragged. Screen check at 1440 and 390 px, light and dark.

## What does CQ13 change?
- `soft` 0 to 100, a layer's own edge blurred: far things, glows, a shadow on the ground. `inner` {light, shade, size, angle}, a light edge toward the light and a shade away from it: a flat shape reads as round.
- Shapes, texts and pictures take both. Two parts after Shadow, "Soft edge" (one slider row) and "Inner light" (tiles None, Light, Strong, then a Details fold as Shadow has it, `ui/image-editor-shadow.md`).
- Where a canvas has no `filter`, the save blurs as glass does (`M.glassBlurPixels()`). `ws_canvas_look_text()`, the assistants and the guide's Looks part name both.

## What does CQ14 change?
- With nobody in the panel the five-minute job draws a language's picture (`core/picture-text-auto-server.md`) and an agent's canvas is drawn at its save, but only while `data/fonts` holds the file of each word's font. It comes there only when somebody turns a text into an outline, so a site mostly lacks Inter, the default font.
- The fetch inside `pg_image_editor_action_font()` becomes a function of its own; before it draws, the job calls it once for each face the waiting documents name, with the action's limits. An agent's save does so within the time its request has left, else the canvas waits for a browser as today; a visitor's request never does.
- An agent's text has an estimated width (half its size a letter) until a browser fits it. The server lays it out at its real width from the box's left side, so a centred or right-aligned word stands off: 6.4 px for "TR" at 36 px, 8.2 px for the two lines of the bubble. `pg_image_draw_plan()` moves the box as the model's `textFit()` does.
- Measure: `scene-plain.svg` with its words as text layers, by the server and by the editor: every word within a pixel.

## What does CQ14b change?
- CQ14's measure left two of the scene's fourteen words off, "Tarih yeni," 3.6 px and "Yedek parça" 2.2 px: `pg_image_draw_text_layout()` adds up single letters.
- A new file reads the pair adjustments of a font file in `data/fonts` (the GPOS pair table, else `kern`), once a face a request; the layout asks it for each pair, as the model's `textLayout()` places letters (CQ10). A table that cannot be read: drawn as today.
- Measure: all fourteen words within a pixel.

## What is not in the plan?
- A 3D scene or an HTML artifact as a layer: a 3D render comes in as a picture with words laid over it, which works today.
- Slanted words, words on a path, right-to-left words: they stay in the drawing and are named (CQ3).
- Another file format for a canvas in Files: a visitor gets the PNG as WebP where the site's switch is on (`platform/image-same-address.md`; the scene 624 KB, sent as 39 KB).
- A model that makes pictures, illustration sets, an Imagick port of the looks (`workflow/decisions-made-product-251.md`). A photo with words, and an svg layer where ImageMagick has no librsvg reader, wait for an open panel page as today.

## What is open?
- Whether Pinegrap AI looks at its own drawing and corrects it once: one more model call for each drawing. A question for the owner, with CQ9's figures; no step waits for it.

Related: docs/memory/plans/canvas-drawing-quality.md, docs/memory/workspace/canvas-look-fields.md, docs/memory/ui/image-editor-modern-looks.md
