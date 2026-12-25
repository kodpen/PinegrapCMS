---
name: server-drawn-canvas-hunt
description: Bug hunt of an agent's canvas drawn by the server (includes/fn/image_draw.php, includes/workspace/canvas_draw.php): no fault found, what was compared with the editor and read clean
---

## Which area?
- `includes/fn/image_draw.php` (the plan, the font reader, the probe, the guards, the painting) and `includes/workspace/canvas_draw.php` (`ws_canvas_draw_now()`, the picture resolver), with every caller that keeps an agent's version (`api_canvas.php`, `api_canvases.php`, `canvas_ai.php`). Tests: `tests/image_draw_test.php`, `image_draw_data_test.php`, `workspace_agent_canvas_test.php`.

## What did it find?
- No fault to fix. The hunt's PR adds only this file.

## What was compared with the editor and read clean?
- Text: `pg_image_draw_text_layout()` against `M.textLayout()` (line height default, spacing after each letter but the last, the caret's room, ascent and descent defaults, align); the box is the layout's, not the layer's `w`, as `textPaint()` draws it; background corners as `roundRect()` clamps them.
- Shapes: outline order and corner clamp as `roundedD()` / `ellipseD()`, stroke default 1 and none at 0 as `drawnPaint()`, dashes as `M.dashFor()`, soft fill at 0.28 with the layer's opacity.
- Glyphs as `glyphPaint()` (`M.glyphSize()`), pictures stretched into their box as `picturePaint()`, svg layers as `svgPictureSrc()` (the view box grown to all it draws, no aspect kept, clipped to that), group opacity as `M.groupAlpha()`, the artboard as `drawArtboard()` after `M.canvasOpenDoc()` (scenes draw the open one's `layers`).
- The cmap format 4 and hmtx reading, the weight class and italic check, the font path quoting, the letter, layer, pixel and time limits.
- svg layers: references to files or addresses (`use`, `fill:url()`, markers, style rules) are stripped by `pg_svg_sanitize()` before librsvg reads them.
- `ws_canvas_draw_now()`: the same claim (`doc_hash`), writes and roll back as `ws_canvas_picture_take()`; every agent version kept pending is followed by a draw; pictures only from a message of the channel, a public file or the canvas's own folder.

## What was left alone, being decided or harmless?
- A field the renderer does not know, a mirrored text, picture or icon, a system font list, a weight outside the font link's faces, `\r` in a text: all wait for a browser (refused, never drawn wrong).
- A soft fill in `#rgb`: the editor's `M.fillFor()` tints it black, the server in its colour; every writer stores `#rrggbb` (`ws_canvas_write_colour()`), so no agent's canvas holds one.
