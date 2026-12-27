---
name: canvas-check-boxes-and-letters
description: The check of a canvas's drawing: which shapes hold words and which are a glow, how wide its letters are estimated (İ, accents) and when a text's pad counts
---

## Which shapes can be the box words stand in?
- A straight rect, circle or ellipse, of a drawing or a layer, seen at `ws_canvas_check_faint()` (a tenth) or more: at a tenth black on white is #e6e6e6, a contrast of 1.25 to 1, so below it nobody sees an edge; glass cards of white at 10 % and more stay boxes.
- The opacity counted is the paint's weakest: a gradient's lowest stop (`stop-opacity` times the colour's own alpha, through `href`, from `svgDefs` too), `ws_canvas_check_paint()`. A line round the shape that is seen makes it a box again.
- A drawn layer: `grad` stops the same way, the light fill as 0.28, a Soft edge of 20 or more is a glow (`ws_canvas_check_layer_paint()`).
- A round shape the artboard's edge cuts is a ground (a sun, a blob); a rect that starts at the edge is still a panel.
- Never a box: a line, a path, a polygon, anything with a filter, a mask or a clip path. A card drawn as a path is therefore not checked.
- Under a shape that is no box the next one below is looked at.

## The check says words are wider than a box where there is only a glow?
- Fixed in PR #22222: a poster whose circle faded out to nothing had its title and line reported `wide`, and the assistant spent a round mending a sound drawing.

## How wide is a letter estimated?
- `pg_pptx_canvas_measure()` (`includes/fn/office_pptx_canvas.php`): narrow, wide, capital, other. `pg_pptx_canvas_plain_letters()` first puts a marked letter under the one it is drawn on: İ Í Ì Î Ï an I, í î ï an i, œ æ Œ Æ an m or M, ’ ‘ an apostrophe. A new letter goes into that table.
- The server's renderer is asked first where it has the font; the estimate is for a server without Imagick, a font not fetched and the words inside an svg layer.
- Measured over 21 faces (PR #22222): the letters of the table were off by 27 hundredths of the size, now 8; 22 headlines by 15 %, now 11 %. (confirmed 1, 2026-12-27)
- Condensed capitals are still taken too wide: Bebas Neue +58 %, Anton +37 %, Oswald +24 %. A wide heavy one too narrow: Archivo Black -20 %.
- The same function breaks the paragraphs of an opened .pptx: a text of Turkish capitals was taken for 7 to 15 % too wide, now -6 to +2 %.

## When does a text's pad count?
- Only with a background (`bg`), as the editor and `pg_image_draw_text_layout()` lay it out: `ws_canvas_check_measured()`.

## Tests?
- `tests/workspace_canvas_check_test.php`, `tests/office_pptx_canvas_test.php`.

Related: docs/memory/workspace/assistant-looks-at-canvas.md, docs/memory/platform/office-pptx-canvas-mapper.md
