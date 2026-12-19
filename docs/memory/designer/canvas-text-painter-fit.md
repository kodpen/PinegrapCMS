---
name: canvas-text-painter-fit
description: Why a text drawn by a painter with no stage (background PNG, download, PDF) is placed at its box fitted to the measured layout, not at the stored x
module: image_editor
---

## Where does a painter with no stage place a text?
- At `M.textFit(l, layout)`: the box fitted to the layout measured in this browser, the aligned side kept (left keeps x, centre keeps the middle, right keeps the right edge). `textPaint()` in `assets/js/pg_image_editor_text.js` does it, as the stage's `textNode()` does before drawing.
- Painters with no stage: the Assistant's background pieces (`pg_assistant_pieces.js`), downloads and PDFs (`PgImageEditor.parts.makeDownload()`), the Workspace card picture (`workspace_canvas_picture.js`), the language queue (`drawWaiting()`).

## Why was it wrong before?
- A document written by the server (`includes/workspace/canvas_edit.php`, `ws_canvas_write_text_box()`) holds an estimated `w`. The open canvas refits each text in `textNode()`, so its save was right; a painter never runs `textNode()` and drew from the stored `x` with the measured width.
- Symptom: an Assistant product card PNG had its centred "YENİ" badge text at x 883 instead of 840, the name and price about 25 px right, right-aligned prices off by about 8 px.
- The fonts were not the cause: `layersReady()` waits for `loadTextFont()` (the stylesheet, then `document.fonts.load()` per face and letters) before any painter draws.

## What does an animated text turn about?
- `paintMoving()` (`pg_image_editor_render.js`) fits a text's box first, so its turn and scale centre is the fitted box's middle. The letters typed so far (`chars`) are painted with `w: 0`, so they start where the whole text starts and do not move with the shorter text.
