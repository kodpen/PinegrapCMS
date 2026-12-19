---
name: canvas-modern-looks
description: Plan (owner 2026-12-18): modern looks on the Artifact Canvas in four packages (surface, text, layout and speed, content), surface first; steps ML1-ML21 in four step files
priority: 6
---

## What is it for?
- Owner (2026-12-18, agent channel messages 3414 and 3420): he asked what would let the canvas make more modern content; of the four packages proposed he chose all of them, the surface first (`workflow/decisions-made-product-251.md`).
- The finding (the channel's note of that day): ready content came in November (`ui/image-editor-content.md`); what is missing is the surface. Every fill is one flat colour: no gradient, no texture, no blend mode, and only text has a shadow control. Those make the look of 2026: grainy gradients, texture, big and bent type, bento layouts, glass as a second voice.

## Which packages, in which order?
- Architect (2026-12-19): two steps at a time, one from each lane, each lane in its order. One step at a time left nineteen of twenty worker places to hunts while seventeen steps waited.
- Lane 1: ML5, ML6, ML7, ML17, ML16, ML15. Lane 2: ML8, ML9, ML10, ML11, ML12, ML13, ML14. ML10 waits for ML6 too (its Effects part joins ML6's Shadow part), ML14 for ML6 (both draw in the photo frames' panel), ML15 for ML10 (it copies the text effects).
- ML18 to ML21 come after both lanes, one at a time.
- The two steps meet in `pg_image_editor_model.js` (each in its own section, `workflow/held-file-bundled-sources.md`) and in `includes/fn/image_editor.php`: there each adds only its own strings function and its own rows, away from the other's (`workflow/held-file-registry-rows.md`, allowed for this plan's two lanes). A hunk inside a function the other step changes waits for it to land.
- 1 Surface, ML1 to ML7 (`canvas-modern-looks-steps.md`): gradient, blend modes, texture, shadow on shapes and pictures, duotone.
- 2 Text, ML8 to ML12 (`-steps-2.md`): curved text, gradient and picture fill, hollow, echo, splice, highlight, text that appears word by word.
- 3 Layout and speed, ML13 to ML17 (`-steps-3.md`): layout grids, device frames, copy and paste style, the eyedropper, apply a look, glass.
- 4 Content, ML18 to ML21 (`-steps-4.md`): fourteen new designs, the assistant and agents, close-out.

## What holds for every step?
- Own code, no library, no schema: a look is a field of the layer or the document (`ui/image-editor-overview.md`). No AI picture generation and no illustration sets (`ui/image-editor-content-sources.md`).
- Twice from the same numbers: one pure function in the model per look (tests under Node, red first), drawn by the layer's `node()` on the stage and its `paint()` on the save's canvas (`ui/image-editor-parts.md`). The step saves a PNG on a sandbox and lays it beside the stage at 100 %.
- Every new field is optional and its absence is today's look. A document saved before draws as before and is never rewritten.
- The server's own drawing (`platform/image-server-draw.md`) leaves a document with a field it does not know to a browser. Each step adds the test that its field does so, a new value of a known field too; nothing is ported to Imagick here.
- An SVG file keeps a look only as markup `pg_svg_sanitize()` keeps today; its list is not widened without the architect. A look it cannot keep is not offered on an opened SVG.
- Frames and video come through `renderFrame()` and the same `paint()`: each step plays a moving layer with its look and saves a GIF.
- The document's limits stay (1 MB, no inline pixels): a texture is made from a seed, never stored.
- Controls and words: `plans/canvas-modern-looks-screens.md`. The one part of its own kind, the gradient bar, is drawn: `ui/image-editor-fill-drawing.md`.
- A step opens the canvas on a sandbox (a blank canvas, a photo, both themes, a phone's width) and fills its "Screen check".

Related: docs/memory/plans/canvas-modern-looks-steps.md, docs/memory/plans/canvas-modern-looks-screens.md, docs/memory/ui/image-editor-overview.md
