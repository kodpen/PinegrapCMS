---
name: canvas-check-boxes-and-letters
description: The check of a canvas's drawing: which shapes hold words and which are a glow, how wide its letters are estimated (İ, accents) and when a text's pad counts
---

## The check says words are wider than a box where there is only a glow?
- A shape whose fill fades out to nothing (a gradient with a stop at opacity 0) holds no words, nor one too faint to be seen as a box: `ws_canvas_check_drawing()` in `includes/workspace/canvas_check.php`.

## The check takes a Turkish headline for wider than it is drawn?
- `pg_pptx_canvas_measure()` gives a letter with a mark the width of the letter it is drawn on: İ is an I, not a wide capital.
- `ws_canvas_check_measured()` adds the layer's `pad` only where the text has a background, as the editor and `image_draw.php` do.

Related: docs/memory/workspace/assistant-looks-at-canvas.md
